// Review screenshots for template work (dev tool, not shipped).
// Usage: node Build/Scripts/shoot.mjs <outDir> <url> [url2 ...]
// Captures each URL at 1440x900 (fold + full page capped at 5000 px) and 390x844 (fold).
// Playwright is borrowed from the desiderio clone's node_modules (lab convention); the
// in-app browser pane cannot load ddev assets.
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';

const require = createRequire(new URL('../../../desiderio/package.json', import.meta.url));
const { chromium } = require('playwright');
const [outDir, ...urls] = process.argv.slice(2);
if (!outDir || urls.length === 0) {
  console.error('usage: node Build/Scripts/shoot.mjs <outDir> <url>...');
  process.exit(2);
}
mkdirSync(outDir, { recursive: true });
const browser = await chromium.launch();
let i = 0;
for (const url of urls) {
  i++;
  for (const [tag, viewport] of [['desktop', { width: 1440, height: 900 }], ['mobile', { width: 390, height: 844 }]]) {
    const context = await browser.newContext({ viewport, deviceScaleFactor: 1, reducedMotion: 'reduce', ignoreHTTPSErrors: true });
    const page = await context.newPage();
    try {
      await page.goto(url, { waitUntil: 'networkidle', timeout: 45000 }).catch(() => page.goto(url, { waitUntil: 'load', timeout: 45000 }));
      // Scroll once so lazy images and reveal-on-scroll sections render.
      await page.evaluate(async () => {
        for (let y = 0; y < document.body.scrollHeight; y += 600) {
          window.scrollTo(0, y);
          await new Promise((resolve) => setTimeout(resolve, 120));
        }
        window.scrollTo(0, 0);
      });
      await page.waitForTimeout(800);
      const base = `${outDir}/p${i}-${tag}`;
      await page.screenshot({ path: `${base}-fold.png` });
      if (tag === 'desktop') {
        const height = await page.evaluate(() => document.documentElement.scrollHeight);
        await page.screenshot({ path: `${base}-full.jpg`, type: 'jpeg', quality: 70, fullPage: true, clip: { x: 0, y: 0, width: 1440, height: Math.min(height, 5000) } });
      }
      console.log(`ok ${tag} ${url} -> ${base}`);
    } catch (error) {
      console.log(`fail ${tag} ${url}: ${error.message.split('\n')[0]}`);
    }
    await context.close();
  }
}
await browser.close();
