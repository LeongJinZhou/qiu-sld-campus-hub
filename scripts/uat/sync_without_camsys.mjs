// Browser test for SLD Admin > Student records sync on a server without camsys (CAMSYS_HOST empty), like Plesk:
// "Sync now" is off and says why, no database error text (SQLSTATE, hosts, queries) appears anywhere on the page,
// a forced press gets a plain message, and Refresh from directory still works. Needs DEMO_LOGIN=true, a Super Admin
// and DIRECTORY_LINK set. Usage: node scripts/uat/sync_without_camsys.mjs http://127.0.0.1:8090/campus-hub [email] [shots]
import { chromium } from 'playwright';

const [baseArg, emailArg, shots] = process.argv.slice(2);
const base = (baseArg || 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const email = emailArg || 'superadmin.demo@qiu.edu.my';
const failures = [];
const leak = /SQLSTATE|qapi_registration|Connection: camsys/;

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && failures.push(`console error: ${m.text().slice(0, 160)}`));

await page.goto(`${base}/dev/login-as`);
const xsrf = async () => decodeURIComponent((await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '');
await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': await xsrf(), Accept: 'application/json' }, maxRedirects: 0 });

await page.goto(`${base}/admin/sync`, { waitUntil: 'networkidle' });
if (!(await page.getByRole('button', { name: 'Sync now' }).isDisabled())) failures.push('Sync now is not disabled without camsys');
if (!(await page.getByText(/camsys is not connected/).count())) failures.push('no note that camsys is not connected');
if (leak.test(await page.content())) failures.push('database error text is on the page');

const forced = await ctx.request.post(`${base}/admin/sync`, { headers: { 'X-XSRF-TOKEN': await xsrf() }, maxRedirects: 0 });
if (forced.status() !== 302) failures.push(`forced Sync now answered ${forced.status()}, expected a redirect`);
await page.goto(`${base}/admin/sync`, { waitUntil: 'networkidle' });
if (!(await page.getByText(/camsys is not connected on this server/).count())) failures.push('forced Sync now gave no plain message');
if (leak.test(await page.content())) failures.push('database error text after a forced press');

await page.getByRole('button', { name: 'Refresh from directory' }).click();
await page.getByText(/Directory read: \d+ people/).waitFor({ timeout: 30000 }).catch(() => failures.push('directory refresh gave no success message'));
if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)) failures.push('page scrolls sideways on a phone');
if (shots) await page.screenshot({ path: `${shots}/sync-no-camsys-phone.png`, fullPage: true });
await browser.close();

if (failures.length) {
    console.error('FAIL sync without camsys\n' + failures.join('\n'));
    process.exit(1);
}
console.log('PASS sync without camsys');
