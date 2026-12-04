// Browser test for the event committee on a proposal: part of a name finds the student, emptying the search box
// leaves no spinner, people picked without pressing Add are listed for confirmation at Sign & submit, and
// confirming saves them. Creates one draft event in the given club. Needs DEMO_LOGIN=true and a club president.
// Usage: node scripts/uat/proposal_committee.mjs <base> <president-email> <club-slug> <name-part-1> <name-part-2> [shots]
import { chromium } from 'playwright';

const [baseArg, email, club, partA, partB, shots] = process.argv.slice(2);
if (!email || !club || !partA || !partB) throw new Error('Usage: <base> <president-email> <club-slug> <name-part-1> <name-part-2> [shots]');
const base = (baseArg || 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const failures = [];

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
const page = await ctx.newPage();
// A busy host answers 503 "Campus Hub is busy" (the Plesk gateway runs only 2 requests at once); the app must send
// again quietly. Those 503s are expected in the console; the white "busy" box (Inertia's error frame) is a failure.
page.on('console', (m) => m.type() === 'error' && !/503/.test(m.text()) && failures.push(`console error: ${m.text().slice(0, 160)}`));
let busyAnswers = 0;
page.on('response', (r) => r.status() === 503 && busyAnswers++);
const busyBox = async (step) => {
    for (const frame of page.frames()) {
        if (frame === page.mainFrame()) continue;
        const text = await frame.locator('body').innerText().catch(() => '');
        if (text.includes('Campus Hub is busy')) return failures.push(`white "busy" box shown ${step}`);
    }
};
const signIn = async () => {
    for (let attempt = 0; attempt < 20; attempt++) {
        const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN');
        const res = await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''), Accept: 'application/json' }, maxRedirects: 0 });
        if (res.status() !== 503) return;
        await page.waitForTimeout(500);
    }
};
await page.goto(`${base}/dev/login-as`);
await signIn();
// Full page loads are sent again by the service worker (HTTPS or localhost only), as for returning visitors.
await page.evaluate(() => ('serviceWorker' in navigator && navigator.serviceWorker.getRegistration() ? Promise.race([navigator.serviceWorker.ready, new Promise((r) => setTimeout(r, 5000))]) : null)).catch(() => null);

const later = new Date(Date.now() + 40 * 86400000).toISOString().slice(0, 10);
await page.goto(`${base}/clubs/${club}/events/create`, { waitUntil: 'networkidle' });
// A sign-in pop-up (e.g. a committee fee owed) may be open: close it.
if (await page.locator('dialog[open]').count()) await page.keyboard.press('Escape');
await page.getByLabel('Event name').fill(`Committee test ${Date.now()}`);
await page.getByLabel('Expected participants').fill('30');
await page.getByLabel('Starts').fill(`${later}T18:00`);
await page.getByLabel('Ends').fill(`${later}T21:00`);
await page.getByRole('button', { name: 'Create and open proposal' }).click();
await page.waitForURL(/\/proposal/, { timeout: 30000 }).catch(() => failures.push('proposal did not open'));
await busyBox('when the proposal opened');

const boxes = page.locator('input[role="combobox"]'); // the person search boxes (selects are comboboxes too)
const pick = async (index, part) => {
    await boxes.nth(index).fill(part);
    const option = page.locator('ul[role="listbox"] li[role="option"]').first();
    await option.waitFor({ timeout: 10000 }).catch(() => failures.push(`no match for "${part}"`));
    await boxes.nth(index).press('Enter');
};
await pick(0, partA);
await pick(0, partB); // the first box is now the next empty slot (Vice President)

// Emptying a search box must not leave the spinner running.
await boxes.nth(0).fill('ta');
await boxes.nth(0).fill('');
await page.waitForTimeout(800);
if (await page.locator('.animate-spin').count()) failures.push('spinner still running after emptying the search box');

await page.getByRole('button', { name: 'Sign & submit' }).click();
const dialog = page.locator('dialog[open]', { hasText: 'Confirm the event committee' });
await dialog.waitFor({ timeout: 10000 }).catch(() => failures.push('no confirmation of the filled-in positions'));
if (!(await dialog.getByText('President', { exact: true }).count())) failures.push('President not listed for confirmation');
if (shots) await page.screenshot({ path: `${shots}/committee-confirm.png` });
await dialog.getByRole('button', { name: 'Yes, add and continue' }).click();
await page.getByText(/Still needed: Secretary, Treasurer/).waitFor({ timeout: 30000 }).catch(() => failures.push('President and Vice President were not saved'));
await busyBox('after confirming the committee');
await browser.close();
console.log(`busy answers sent again quietly: ${busyAnswers}`);

if (failures.length) {
    console.error('FAIL proposal committee\n' + failures.join('\n'));
    process.exit(1);
}
console.log('PASS proposal committee');
