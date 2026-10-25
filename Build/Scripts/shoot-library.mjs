// Element library previews (Architecture.md §7, AddingATemplate.md step 11a; dev tool, not shipped).
// Usage:
//   ddev typo3 desiderio:library:urls --site=template-<slug> --json > Build/.cache/<slug>/library-urls.json
//   node Build/Scripts/shoot-library.mjs Build/.cache/<slug>/library-urls.json Build/.cache/<slug>/library
// Opens every preview URL at 1280 px (the width the Visual Editor's "+" panel renders previews at),
// checks the answer (HTTP 200, the theme's <body data-tpl-template>, exactly one element in
// main.tpl-element-preview, no site header/footer/navigation, no console error) and saves a full
// capture per CType (<nn>-<cType>.png, lazy images decoded first). Writes report.json; exit 1 when a
// check fails. Playwright comes from the desiderio clone's node_modules (lab convention).
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const require = createRequire(new URL('../../../desiderio/package.json', import.meta.url));
const { chromium } = require('playwright');
const [urlsFile, outDir] = process.argv.slice(2);
if (!urlsFile || !outDir) {
  console.error('usage: node Build/Scripts/shoot-library.mjs <library-urls.json> <outDir>');
  process.exit(2);
}
const raw = readFileSync(urlsFile, 'utf8');
const entries = JSON.parse(raw.slice(raw.indexOf('[')));
mkdirSync(outDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1, ignoreHTTPSErrors: true });
const report = [];
let failed = false;
for (const [index, entry] of entries.entries()) {
  const page = await context.newPage();
  const errors = [];
  page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
  page.on('pageerror', (error) => errors.push(String(error)));
  const response = await page.goto(entry.url, { waitUntil: 'load', timeout: 290000 });
  await page.evaluate(async () => {
    for (const img of document.querySelectorAll('img')) {
      img.loading = 'eager';
    }
    await Promise.all([...document.images].map((img) => img.decode().catch(() => null)));
  });
  await page.waitForTimeout(700);
  const facts = await page.evaluate(() => {
    const main = document.querySelector('main.tpl-element-preview');
    return {
      template: document.body.getAttribute('data-tpl-template'),
      modules: document.body.getAttribute('data-tpl-modules'),
      htmlClass: document.documentElement.className,
      robots: document.querySelector('meta[name="robots"]')?.content ?? '',
      title: document.title,
      mains: document.querySelectorAll('main').length,
      elements: main ? main.children.length : 0,
      chrome: document.querySelectorAll('body > header, body > footer, body > nav, .site-header, .site-footer').length,
      height: document.body.scrollHeight,
      text: (main?.innerText ?? '').replace(/\s+/g, ' ').trim().slice(0, 140),
    };
  });
  const file = `${outDir}/${String(index + 1).padStart(2, '0')}-${entry.cType}.png`;
  await page.screenshot({ path: file, fullPage: true });
  const status = response?.status() ?? 0;
  const ok = status === 200 && facts.template && facts.mains === 1 && facts.elements >= 1 && facts.chrome === 0 && errors.length === 0;
  failed ||= !ok;
  report.push({ cType: entry.cType, uid: entry.uid, status, ok, file, errors, ...facts });
  console.log(`${ok ? 'ok  ' : 'FAIL'} ${status} ${entry.cType} uid ${entry.uid} ${facts.height}px ${facts.template} "${facts.text.slice(0, 60)}"${errors.length ? ' errors: ' + errors.join(' | ') : ''}`);
  await page.close();
}
await browser.close();
writeFileSync(`${outDir}/report.json`, JSON.stringify(report, null, 2) + '\n');
process.exit(failed ? 1 : 0);
