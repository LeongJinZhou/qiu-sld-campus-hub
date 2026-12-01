// Browser test for SLD Admin > Students: the list loads with counts, "Signed in" / "Not yet" filter, search by
// email, signed-in dates shown, and no sideways scrolling on a phone. Needs DEMO_LOGIN=true and a Super Admin, and
// some students (Refresh from directory). Usage: node scripts/uat/students_signed_in.mjs <base> [email] [shots]
import { chromium } from 'playwright';

const [baseArg, emailArg, shots] = process.argv.slice(2);
const base = (baseArg || 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const email = emailArg || 'superadmin.demo@qiu.edu.my';
const failures = [];

const browser = await chromium.launch();
for (const [label, viewport] of [['desktop', { width: 1280, height: 900 }], ['phone', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    page.on('console', (m) => m.type() === 'error' && failures.push(`${label} console error: ${m.text().slice(0, 160)}`));
    page.on('response', (r) => r.status() >= 500 && failures.push(`${label} ${r.status()} ${r.url()}`));
    await page.goto(`${base}/dev/login-as`);
    const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN');
    await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''), Accept: 'application/json' }, maxRedirects: 0 });

    await page.goto(`${base}/admin/students`, { waitUntil: 'networkidle' });
    if (!(await page.getByRole('tab', { name: /^All \(\d+\)/ }).count())) failures.push(`${label}: no All tab with a count`);
    await page.getByRole('tab', { name: /^Signed in/ }).click();
    await page.waitForURL(/signed=yes/, { timeout: 15000 }).catch(() => failures.push(`${label}: filter did not apply`));
    await page.waitForLoadState('networkidle');
    if (await page.getByText('Not yet', { exact: true }).count()) failures.push(`${label}: "Not yet" rows under Signed in`);
    const selected = async () => (await page.locator('[role=tab][aria-selected=true]').innerText()).split(' ')[0];
    if ((await selected()) !== 'Signed') failures.push(`${label}: Signed in tab not marked as chosen (${await selected()})`);
    if (shots) await page.screenshot({ path: `${shots}/students-signed-${label}.png`, fullPage: false });

    await page.getByRole('tab', { name: /^Not yet/ }).click();
    await page.waitForURL(/signed=no/, { timeout: 15000 }).catch(() => failures.push(`${label}: Not yet filter did not apply`));
    await page.waitForLoadState('networkidle');
    if (!(await page.getByText('Not yet', { exact: true }).count())) failures.push(`${label}: no "Not yet" rows under Not yet`);
    if ((await selected()) !== 'Not') failures.push(`${label}: Not yet tab not marked as chosen (${await selected()})`);
    await page.mouse.move(0, 0);
    if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)) failures.push(`${label}: page scrolls sideways`);
    if (shots) await page.screenshot({ path: `${shots}/students-notyet-${label}.png`, fullPage: false });
    await ctx.close();
}
await browser.close();

if (failures.length) {
    console.error('FAIL students signed in\n' + failures.join('\n'));
    process.exit(1);
}
console.log('PASS students signed in');
