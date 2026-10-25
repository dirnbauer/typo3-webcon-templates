// Refresh the lab's stored backend session for Playwright (dev tool, not shipped).
// Usage: node packages/webcon_templates/Build/Scripts/backend-login.mjs
// Opens a browser window at the TYPO3 backend; sign in yourself (the script never
// handles a password). The session is saved to var/playwright-backend/backend-state.json,
// which review, Visual Editor and film captures reuse.
import { createRequire } from 'node:module';
import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const lab = resolve(dirname(fileURLToPath(import.meta.url)), '../../../..');
const require = createRequire(resolve(lab, 'packages/desiderio/package.json'));
const { chromium } = require('playwright');
const state = resolve(lab, 'var/playwright-backend/backend-state.json');
const base = process.env.LAB_BASE ?? 'https://webconsulting-typo3-lab.ddev.site';

mkdirSync(dirname(state), { recursive: true });
const browser = await chromium.launch({ headless: false });
const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 900 } });
const page = await context.newPage();
await page.goto(`${base}/typo3/`, { waitUntil: 'domcontentloaded' });
console.log('Sign in to the TYPO3 backend in the window that opened (30 minutes max).');
// Poll instead of page.waitForURL(): switching the login provider (?loginProvider=…),
// an SSO redirect or a popup aborts single navigations, which waitForURL reports as an error.
const signedIn = /\/typo3\/(main|module)/;
const deadline = Date.now() + 30 * 60 * 1000;
while (!context.pages().some((p) => signedIn.test(p.url()))) {
    if (Date.now() > deadline || context.pages().length === 0) {
        console.error('No signed-in backend page within 30 minutes (or the window was closed).');
        await browser.close();
        process.exit(1);
    }
    await new Promise((resolve) => setTimeout(resolve, 1000));
}
// Let the backend finish setting its cookies before saving them.
await new Promise((resolve) => setTimeout(resolve, 2000));
await context.storageState({ path: state });
console.log(`Saved the signed-in session to ${state}`);
await browser.close();
