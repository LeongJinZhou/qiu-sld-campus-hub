// Renders the email banner frames as PNGs, then assemble.php joins them into public/brand/email-banner.gif.
// Usage: node tools/email-banner/frames.mjs <empty-folder>  then  php tools/email-banner/assemble.php <folder> public/brand/email-banner.gif
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const FRAMES = 24;
const out = process.argv[2];
if (!out) throw new Error('Give an output folder.');
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 200 } });
await page.goto(pathToFileURL(join(dirname(fileURLToPath(import.meta.url)), 'banner.html')).href);
for (let i = 0; i < FRAMES; i++) {
    const t = i / FRAMES;
    const pulse = (Math.sin(t * Math.PI * 4) + 1) / 2;
    await page.evaluate(([tt, p]) => {
        document.documentElement.style.setProperty('--t', String(tt));
        document.documentElement.style.setProperty('--pulse', String(p));
    }, [t, pulse]);
    await page.screenshot({ path: join(out, `f${String(i).padStart(2, '0')}.png`), clip: { x: 0, y: 0, width: 1200, height: 200 } });
}
await browser.close();
console.log(`${FRAMES} frames in ${out}`);
