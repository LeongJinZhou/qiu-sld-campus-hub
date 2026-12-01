// Browser test for the one-click database update on SLD Admin > Student records sync (hosting without a terminal).
// Start with at least one database update waiting (e.g. `php artisan migrate:rollback --step=1` on a test copy).
// Checks: the banner and Update database button show, Refresh is off until then, one press applies the update, the
// banner goes away and Refresh from directory works. Needs DEMO_LOGIN=true, a Super Admin and DIRECTORY_LINK set.
// Usage: node scripts/uat/update_database.mjs http://127.0.0.1:8090/campus-hub [email] [screenshot-folder]
import { chromium } from 'playwright';

const [baseArg, emailArg, shots] = process.argv.slice(2);
const base = (baseArg || 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const email = emailArg || 'superadmin.demo@qiu.edu.my';
const failures = [];

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1280, height: 860 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && failures.push(`console error: ${m.text().slice(0, 160)}`));
page.on('response', (r) => r.status() >= 500 && failures.push(`${r.status()} ${r.url()}`));

await page.goto(`${base}/dev/login-as`);
const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN');
await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''), Accept: 'application/json' }, maxRedirects: 0 });

await page.goto(`${base}/admin/sync`, { waitUntil: 'networkidle' });
const update = page.getByRole('button', { name: 'Update database' });
if (!(await update.count())) failures.push('no Update database button while an update waits');
else {
    if (!(await page.getByRole('button', { name: 'Refresh from directory' }).isDisabled())) failures.push('Refresh is on before the update');
    if (shots) await page.screenshot({ path: `${shots}/update-database-before.png` });
    await update.click();
    await page.getByText(/Database updated \(\d+ change/).waitFor({ timeout: 60000 }).catch(() => failures.push('no success message after Update database'));
    if (await page.getByRole('button', { name: 'Update database' }).count()) failures.push('banner still there after the update');
    await page.getByRole('button', { name: 'Refresh from directory' }).click();
    await page.getByText(/Directory read: \d+ people/).waitFor({ timeout: 30000 }).catch(() => failures.push('directory refresh failed after the update'));
    if (shots) await page.screenshot({ path: `${shots}/update-database-after.png` });
}
await browser.close();

if (failures.length) {
    console.error('FAIL update database\n' + failures.join('\n'));
    process.exit(1);
}
console.log('PASS update database');
