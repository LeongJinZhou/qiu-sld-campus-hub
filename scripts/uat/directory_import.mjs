// Main-path browser test for the QIU Directory Hub import (SLD Admin > Student records sync > Refresh from directory).
// Needs DEMO_LOGIN=true, a Super Admin in SUPERADMIN_EMAILS, and DIRECTORY_LINK pointing at a hub or a fake feed.
// Checks: the button works, the result message and a "QIU Directory" run row appear, no console errors, no sideways
// scrolling on a phone. Saves screenshots next to this script's output folder when a folder is given.
// Usage: node scripts/uat/directory_import.mjs http://127.0.0.1:8090/campus-hub [email] [screenshot-folder]
import { chromium } from 'playwright';

const [baseArg, emailArg, shots] = process.argv.slice(2);
const base = (baseArg ?? 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const email = emailArg ?? 'superadmin.demo@qiu.edu.my';
const failures = [];

const browser = await chromium.launch();
const ctx = await browser.newContext();
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && failures.push(`console error: ${m.text().slice(0, 160)}`));
page.on('response', (r) => r.status() >= 500 && failures.push(`${r.status()} ${r.url()}`));

await page.goto(`${base}/dev/login-as`);
const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN');
await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''), Accept: 'application/json' }, maxRedirects: 0 });

await page.goto(`${base}/admin/sync`, { waitUntil: 'networkidle' });
const button = page.getByRole('button', { name: 'Refresh from directory' });
if (await button.isDisabled()) failures.push('button is disabled: DIRECTORY_LINK not set on the server');
else {
    await button.click();
    await page.getByText(/Directory read: \d+ people/).waitFor({ timeout: 30000 }).catch(() => failures.push('no success message after the import'));
    if (!(await page.getByRole('cell', { name: 'QIU Directory' }).count())) failures.push('no "QIU Directory" row in the run list');
}
if (shots) await page.screenshot({ path: `${shots}/directory-desktop.png`, fullPage: true });

await page.setViewportSize({ width: 390, height: 780 });
await page.reload({ waitUntil: 'networkidle' });
const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
if (overflow > 1) failures.push(`phone: scrolls sideways by ${overflow}px`);
if (shots) await page.screenshot({ path: `${shots}/directory-phone.png`, fullPage: true });

await browser.close();
console.log(failures.length ? `FAIL\n${failures.join('\n')}` : 'PASS directory import');
process.exit(failures.length ? 1 : 0);
