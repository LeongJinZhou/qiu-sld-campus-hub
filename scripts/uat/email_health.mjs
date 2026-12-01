// Main-path browser test for SLD Admin > Email: the status loads, "Send me a test email" reports success, and a sample
// email shows its label, the "What to do" line and the animated banner. Needs DEMO_LOGIN=true, a Super Admin, and a
// mail server that accepts mail (a local test inbox is fine). Saves screenshots when a folder is given.
// Usage: node scripts/uat/email_health.mjs http://127.0.0.1:8090/campus-hub [email] [screenshot-folder]
import { chromium } from 'playwright';

const [baseArg, emailArg, shots] = process.argv.slice(2);
const base = (baseArg || 'http://127.0.0.1:8090/campus-hub').replace(/\/+$/, '');
const email = emailArg || 'superadmin.demo@qiu.edu.my';
const failures = [];

const browser = await chromium.launch();
for (const [label, viewport] of [['desktop', { width: 1280, height: 860 }], ['phone', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport });
    const page = await ctx.newPage();
    page.on('console', (m) => m.type() === 'error' && failures.push(`${label} console error: ${m.text().slice(0, 160)}`));
    page.on('response', (r) => r.status() >= 400 && failures.push(`${label} ${r.status()} ${r.url()}`));

    await page.goto(`${base}/dev/login-as`);
    const xsrf = (await ctx.cookies()).find((c) => c.name === 'XSRF-TOKEN');
    await ctx.request.post(`${base}/dev/login-as`, { data: { email }, headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf?.value ?? ''), Accept: 'application/json' }, maxRedirects: 0 });

    await page.goto(`${base}/admin/email`, { waitUntil: 'networkidle' });
    if (!(await page.getByRole('status').count())) failures.push(`${label}: no email status`);
    await page.getByRole('button', { name: 'Send me a test email' }).click();
    await page.getByText(/Test email sent to /).waitFor({ timeout: 30000 }).catch(() => failures.push(`${label}: no success message after the test email`));
    if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth)) failures.push(`${label}: page scrolls sideways`);
    if (shots) await page.screenshot({ path: `${shots}/email-admin-${label}.png`, fullPage: true });

    const preview = await ctx.newPage();
    await preview.goto(`${base}/admin/email/preview/approval`, { waitUntil: 'networkidle' });
    if (!(await preview.getByText('Approval needed').count())) failures.push(`${label}: sample email has no label`);
    if (!(await preview.getByText('What to do:').count())) failures.push(`${label}: sample email has no "What to do" line`);
    const banner = await preview.locator('img[src*="brand/email-banner.gif"]').evaluate((img) => img.complete && img.naturalWidth > 0).catch(() => false);
    if (!banner) failures.push(`${label}: banner image did not load`);
    if (shots) await preview.screenshot({ path: `${shots}/email-sample-${label}.png`, fullPage: true });
    await ctx.close();
}
await browser.close();

if (failures.length) {
    console.error('FAIL email health\n' + failures.join('\n'));
    process.exit(1);
}
console.log('PASS email health');
