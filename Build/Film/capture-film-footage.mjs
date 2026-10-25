#!/usr/bin/env node
/**
 * Captures the real footage of the templates film from the lab: scroll clips
 * of the ten home pages, the signature moments, a thumbnail of every page and
 * the Visual Editor at work. Everything lands in
 * ~/.cache/webcon-templates/film/footage/ (outside the lab tree, which Mutagen
 * syncs into the container): one folder of numbered JPEG frames per clip at
 * 30 fps, plus footage.json, which film.html reads.
 *
 *   node Build/Film/capture-film-footage.mjs --sites            # montage + signature clips
 *   node Build/Film/capture-film-footage.mjs --sites=odera,ombra
 *   node Build/Film/capture-film-footage.mjs --pages            # a thumbnail of every page (the wall)
 *   node Build/Film/capture-film-footage.mjs --editor=type      # Visual Editor: click a headline, type
 *   node Build/Film/capture-film-footage.mjs --editor=library   # Visual Editor: the element library, drag one in
 *   node Build/Film/capture-film-footage.mjs --derive           # small frames for the tiles and the wall
 *   node Build/Film/capture-film-footage.mjs --archive          # frames → one near-lossless MP4 per clip, frames deleted
 *   node Build/Film/capture-film-footage.mjs --unpack           # archived clips → frames again, for a new render
 *
 * Scroll clips are stop motion: the page is scrolled to the exact position of
 * every frame and screenshotted, while CSS animations and transitions run at
 * a fifth of their speed (CDP Animation.setPlaybackRate) and the real time
 * between frames is paced to match. Scroll-driven animations follow the
 * scroll position, so they are exact; time-driven ones are close.
 *
 * The Visual Editor footage uses the stored backend session
 * (var/playwright-backend/backend-state.json, refreshed by
 * Build/Scripts/backend-login.mjs) and saves nothing: every write request the
 * session makes is answered locally (the editor's save endpoint gets an empty
 * 200, anything else is aborted), so the page, the workspace and the user's
 * settings stay as they were. It records the screen as a CDP screencast.
 */

import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { homedir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const LAB = resolve(ROOT, '../..');
/** Outside the lab tree, so Mutagen does not copy it into the container (FILM_CACHE overrides). */
const FOOTAGE = join(process.env.FILM_CACHE ?? join(homedir(), '.cache/webcon-templates/film'), 'footage');
const BASE = process.env.LAB_BASE ?? 'https://webconsulting-typo3-lab.ddev.site';
const STATE = join(LAB, 'var/playwright-backend/backend-state.json');
const FPS = 30;
/** Desktop viewport of the clips; 1.25 device pixels make 1920 × 1080 frames. */
const VIEW = { width: 1536, height: 864 };
const DSF = 1.25;

const { chromium } = createRequire(join(LAB, 'packages/desiderio/package.json'))('playwright');

const argument = (name) => process.argv.find((arg) => arg === `--${name}` || arg.startsWith(`--${name}=`))?.split('=')[1] ?? (process.argv.includes(`--${name}`) ? '' : undefined);
const ease = (p) => (p < 0.5 ? 4 * p * p * p : 1 - Math.pow(-2 * p + 2, 3) / 2);
const sine = (p) => -(Math.cos(Math.PI * p) - 1) / 2;
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/**
 * The clips. `path` below /templates/<slug>/; `from`/`to` the scroll range in
 * CSS px; `seconds` the clip length; `hold` how long it rests before moving;
 * `actions` [{at: seconds, run: (page) => …}] for clicks inside the clip.
 */
const CLIPS = [
    // The montage: every home page from the top.
    { name: 'home-odera', slug: 'odera', from: 0, to: 1500, seconds: 3.2, hold: 0.1 },
    { name: 'home-ombra', slug: 'ombra', from: 0, to: 1150, seconds: 3.2, hold: 0.1 },
    { name: 'home-quell', slug: 'quell', from: 0, to: 1300, seconds: 3.2, hold: 0.1 },
    { name: 'home-fernlow', slug: 'fernlow', from: 0, to: 1150, seconds: 3.2, hold: 0.1 },
    { name: 'home-atelier-ko', slug: 'atelier-ko', from: 0, to: 1100, seconds: 3.2, hold: 0.1 },
    { name: 'home-parley', slug: 'parley', from: 0, to: 1100, seconds: 3.2, hold: 0.1 },
    { name: 'home-ocra', slug: 'ocra', from: 0, to: 1150, seconds: 3.2, hold: 0.1 },
    { name: 'home-halftone', slug: 'halftone', from: 0, to: 1000, seconds: 3.2, hold: 0.1 },
    { name: 'home-quiet-pages', slug: 'quiet-pages', from: 0, to: 1000, seconds: 3.2, hold: 0.1 },
    { name: 'home-yoga-fitness', slug: 'yoga-fitness', from: 0, to: 1050, seconds: 3.2, hold: 0.1 },
    // Signature moments.
    { name: 'sig-odera-track', slug: 'odera', from: 3061, to: 6200, seconds: 4.2, hold: 0.2, curve: 'sine' },
    { name: 'sig-odera-cards', slug: 'odera', from: 8700, to: 11000, seconds: 4.2, hold: 0.2, curve: 'sine' },
    { name: 'sig-ombra-menu', slug: 'ombra', from: 2560, to: 3500, seconds: 3.6, hold: 0.2, curve: 'sine' },
    { name: 'sig-halftone-front', slug: 'halftone', from: 700, to: 1900, seconds: 3.6, hold: 0.2, curve: 'sine' },
    {
        name: 'sig-quiet-pages-dark', slug: 'quiet-pages', from: 0, to: 1500, seconds: 4.2, hold: 0.2, curve: 'sine',
        // Light, then the header's own colour-scheme switch.
        actions: [{ at: 2.0, run: (page) => page.evaluate(() => document.querySelector('[data-tpl-theme-toggle]')?.click()) }],
    },
    { name: 'sig-yoga-hero', slug: 'yoga-fitness', from: 0, to: 420, seconds: 3.6, hold: 0.3, curve: 'sine', reload: true },
];

const manifestFile = join(FOOTAGE, 'footage.json');
const manifest = existsSync(manifestFile) ? JSON.parse(readFileSync(manifestFile, 'utf8')) : {};
function remember(name, entry) {
    manifest[name] = { ...entry, fps: FPS, captured: new Date().toISOString() };
    writeFileSync(manifestFile, JSON.stringify(manifest, null, 2) + '\n');
}

/** Waits until every image on the page has loaded, lazy ones included. */
async function settle(page) {
    await page.evaluate(() => document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; }));
    await page.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
    await page.evaluate(async () => {
        await document.fonts.ready;
        await Promise.all([...document.images].map((img) => (img.complete ? null : img.decode().catch(() => {}))));
    });
}

async function captureClip(browser, clip) {
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: VIEW, deviceScaleFactor: DSF, reducedMotion: 'no-preference' });
    const page = await context.newPage();
    const url = `${BASE}/templates/${clip.slug}/${clip.path ?? ''}`;
    await page.goto(url, { waitUntil: 'load', timeout: 180000 });
    await settle(page);
    await page.evaluate((y) => window.scrollTo({ top: y, behavior: 'instant' }), clip.from);
    await page.waitForTimeout(1200);
    await settle(page);
    const cdp = await context.newCDPSession(page);
    await cdp.send('Animation.enable');
    const rate = 0.2;
    await cdp.send('Animation.setPlaybackRate', { playbackRate: rate });

    const dir = join(FOOTAGE, clip.name);
    rmSync(dir, { recursive: true, force: true });
    mkdirSync(dir, { recursive: true });
    const frames = Math.round(clip.seconds * FPS);
    const curve = clip.curve === 'sine' ? sine : ease;
    const pending = [...(clip.actions ?? [])];
    const begin = Date.now();
    for (let frame = 0; frame < frames; frame++) {
        const t = frame / FPS;
        const p = Math.min(1, Math.max(0, (t - clip.hold) / (clip.seconds - clip.hold - 0.15)));
        const y = Math.round(clip.from + (clip.to - clip.from) * curve(p));
        await page.evaluate((top) => window.scrollTo({ top, behavior: 'instant' }), y);
        while (pending.length && pending[0].at <= t) await pending.shift().run(page);
        // Let the page paint the new position, then pace real time to the
        // slowed animation clock: one film frame = (1000 / FPS) / rate ms.
        await page.evaluate(() => new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done))));
        const due = begin + ((frame * 1000) / FPS) / rate;
        if (Date.now() < due) await sleep(due - Date.now());
        await page.screenshot({ path: join(dir, `${String(frame).padStart(4, '0')}.jpg`), type: 'jpeg', quality: 90 });
    }
    await context.close();
    remember(clip.name, { kind: 'scroll', url, frames, width: VIEW.width * DSF, height: VIEW.height * DSF, from: clip.from, to: clip.to });
    console.log(`${clip.name}: ${frames} frames, ${Math.round((Date.now() - begin) / 1000)} s`);
}

/** A thumbnail of every page of the ten sites, for the wall of pages. */
async function capturePages(browser) {
    const rows = spawnSync('ddev', ['mysql', '-N', '-e', [
        'WITH RECURSIVE t AS (SELECT uid, pid, doktype, slug, uid AS root FROM pages WHERE uid IN (7000,7010,7020,7030,7040,7050,7060,7070,7080,7090) AND deleted=0 AND t3ver_wsid=0',
        'UNION ALL SELECT p.uid, p.pid, p.doktype, p.slug, t.root FROM pages p JOIN t ON p.pid=t.uid WHERE p.deleted=0 AND p.t3ver_wsid=0 AND p.sys_language_uid=0)',
        // Pages only: link pages (3) redirect and folders (254) do not render; 237 in all.
        'SELECT root, uid, doktype, slug FROM t WHERE doktype NOT IN (3, 254) ORDER BY root, uid',
    ].join(' ')], { cwd: LAB, encoding: 'utf8' }).stdout.trim().split('\n').map((line) => line.split('\t'));
    const sites = { 7000: 'odera', 7010: 'ombra', 7020: 'quell', 7030: 'fernlow', 7040: 'atelier-ko', 7050: 'parley', 7060: 'ocra', 7070: 'halftone', 7080: 'quiet-pages', 7090: 'yoga-fitness' };
    const dir = join(FOOTAGE, 'pages');
    mkdirSync(dir, { recursive: true });
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 900 }, deviceScaleFactor: 0.5, reducedMotion: 'reduce' });
    const queue = rows.map(([root, uid, doktype, slug], index) => ({ index, uid, doktype, url: `${BASE}/templates/${sites[root]}${slug === '/' ? '/' : slug}` }));
    const done = [];
    await Promise.all(Array.from({ length: Number(argument('workers') || 1) }, async () => {
        const page = await context.newPage();
        while (queue.length) {
            const item = queue.shift();
            const file = join(dir, `${String(item.index).padStart(3, '0')}.jpg`);
            if (!existsSync(file)) {
                try {
                    await page.goto(item.url, { waitUntil: 'load', timeout: 180000 });
                    await page.waitForTimeout(600);
                    await page.screenshot({ path: file, type: 'jpeg', quality: 80 });
                } catch (error) {
                    console.warn(`${item.url}: ${error.message.split('\n')[0]}`);
                    continue;
                }
            }
            done.push(item);
            if (done.length % 20 === 0) console.log(`${done.length} / ${rows.length}`);
        }
        await page.close();
    }));
    await context.close();
    remember('pages', { kind: 'thumbnails', count: rows.length, done: done.length, width: 720, height: 450 });
    console.log(`pages: ${done.length} of ${rows.length}`);
}

// ---------------------------------------------------------------------------
// The Visual Editor
// ---------------------------------------------------------------------------

/** The stored session, reduced to the lab's own cookies. */
function labState() {
    const state = JSON.parse(readFileSync(STATE, 'utf8'));
    const host = new URL(BASE).hostname;
    return { cookies: state.cookies.filter((cookie) => cookie.domain === host), origins: state.origins.filter((origin) => origin.origin === BASE) };
}

/**
 * Nothing the recording does is saved. The editor's save endpoint answers an
 * empty 200, so the editor behaves as after a save; every other write and
 * every request outside the lab is aborted. Returns the log of held requests.
 */
async function guardWrites(context) {
    const held = [];
    await context.route('**/*', async (route) => {
        const request = route.request();
        const url = request.url();
        const method = request.method();
        if (!url.startsWith(BASE)) {
            held.push(`abort external ${method} ${url.slice(0, 120)}`);
            return route.abort();
        }
        const path = new URL(url).pathname;
        const write = method !== 'GET' && method !== 'HEAD';
        const risky = path.startsWith('/typo3/') && /tce_db|record\/commit|record\/process|visual-editor\/save|visual_editor_save|usersetting\/process|workspace\/switch|switch-?user|user\/setup/i.test(path);
        if (write || risky) {
            held.push(`hold ${method} ${path}`);
            if (/save/i.test(path)) return route.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
            return route.abort();
        }
        return route.continue();
    });
    return held;
}

/**
 * Records the screen while `script` runs: a CDP screencast of JPEG frames
 * with their timestamps, turned into a constant 30 fps clip (each film frame
 * shows the newest screencast frame at that time), cropped to the edit frame.
 * The script gets a recorder: `mark(label)` notes a moment, `move(x, y)` and
 * `click(x, y)` drive the mouse and log the pointer path (the screencast has
 * no cursor; film.html draws one along this path), in crop coordinates.
 */
async function screencast(page, name, script, { crop, extra = {} } = {}) {
    const cdp = await page.context().newCDPSession(page);
    const dir = join(FOOTAGE, name);
    rmSync(dir, { recursive: true, force: true });
    const raw = join(dir, 'raw');
    mkdirSync(raw, { recursive: true });
    // Frames go to disk as they arrive; only their times stay in memory.
    const shots = [];
    let stopped = false;
    cdp.on('Page.screencastFrame', async ({ data, metadata, sessionId }) => {
        // A runaway script must not fill the disk: at most ~3 minutes of frames.
        if (shots.length > 9000 || stopped) return;
        writeFileSync(join(raw, `${String(shots.length).padStart(5, '0')}.jpg`), Buffer.from(data, 'base64'));
        shots.push({ t: metadata.timestamp * 1000 });
        await cdp.send('Page.screencastFrameAck', { sessionId }).catch(() => {});
    });
    const viewport = page.viewportSize();
    await cdp.send('Page.startScreencast', { format: 'jpeg', quality: 92, maxWidth: viewport.width, maxHeight: viewport.height, everyNthFrame: 1 });
    await sleep(500);
    const start = Date.now();
    const marks = {};
    const pointer = [];
    const clicks = [];
    const at = () => Date.now() - start;
    const local = (x, y) => [Math.round(x - crop.x), Math.round(y - crop.y)];
    const recorder = {
        mark: (label) => { marks[label] = at(); console.log(`  ${name} ${label} at ${marks[label]} ms`); },
        move: async (x, y) => { await page.mouse.move(x, y); pointer.push([at(), ...local(x, y)]); },
        click: async (x, y) => {
            await page.mouse.move(x, y);
            pointer.push([at(), ...local(x, y)]);
            clicks.push(at());
            await page.mouse.down();
            await sleep(90);
            await page.mouse.up();
        },
        down: async () => { clicks.push(at()); await page.mouse.down(); },
        up: async () => page.mouse.up(),
        sleep,
    };
    await script(recorder);
    await sleep(300);
    await cdp.send('Page.stopScreencast');
    stopped = true;
    const end = Date.now();
    const times = shots.map((shot) => shot.t - start);
    const frames = Math.floor(((end - start) / 1000) * FPS);
    let source = 0;
    for (let frame = 0; frame < frames; frame++) {
        const t = (frame * 1000) / FPS;
        while (source + 1 < times.length && times[source + 1] <= t) source++;
        const from = join(raw, `${String(source).padStart(5, '0')}.jpg`);
        const to = join(dir, `${String(frame).padStart(4, '0')}.jpg`);
        spawnSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', '-i', from, '-vf', `crop=${crop.width}:${crop.height}:${crop.x}:${crop.y}`, '-q:v', '2', to]);
    }
    rmSync(raw, { recursive: true, force: true });
    remember(name, { kind: 'screencast', frames, shots: shots.length, marks, pointer, clicks, crop, ...extra });
    console.log(`${name}: ${frames} frames from ${shots.length} screencast shots (${(shots.length / ((end - start) / 1000)).toFixed(1)}/s), marks ${JSON.stringify(marks)}`);
    return marks;
}

/**
 * Opens the Visual Editor (backend module web_edit, the module
 * friendsoftypo3/visual-editor registers at /typo3/module/web/edit?id=<page>)
 * and returns its edit frame: the page itself with ?editMode=1, same origin.
 */
async function openEditor(page, pageId) {
    await page.goto(`${BASE}/typo3/module/web/edit?id=${pageId}`, { waitUntil: 'domcontentloaded', timeout: 180000 });
    let frame;
    for (let i = 0; i < 360 && !frame; i++) {
        await sleep(500);
        frame = page.frames().find((f) => /[?&]editMode=1/.test(f.url()));
    }
    if (!frame) throw new Error(`No edit frame for page ${pageId}`);
    await frame.waitForLoadState('load', { timeout: 180000 });
    await frame.evaluate(() => document.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; }));
    await sleep(3500);
    return frame;
}

/** Where the edit frame sits on the screen (its iframe box). */
async function frameBox(frame) {
    return (await frame.frameElement()).boundingBox();
}

/** A human mouse path through the recorder: eased, in small steps. */
async function glide(rec, from, to, ms) {
    const steps = Math.max(8, Math.round(ms / 16));
    for (let i = 1; i <= steps; i++) {
        const p = ease(i / steps);
        await rec.move(from.x + (to.x - from.x) * p, from.y + (to.y - from.y) * p);
        await sleep(ms / steps);
    }
    return to;
}

/**
 * The headlines the typing footage works on: plain-text headlines (no
 * accent markup, which the editor shows as typed). `top` scrolls the
 * headline to that many px below the frame's top edge.
 */
const EDITS = [
    { name: 've-type-atelier-ko', slug: 'atelier-ko', pageId: 7040, uid: 161792, words: ', made to last', top: null },
    { name: 've-type-quell', slug: 'quell', pageId: 7020, uid: 161498, words: ', and the light', top: 330 },
    { name: 've-type-yoga-fitness', slug: 'yoga-fitness', pageId: 7090, uid: 162005, words: ' and Joy', top: 300 },
];

/** The viewport that makes the edit frame exactly 1920 × 1080 (module menu 240 px, chrome 185 px). */
const EDITOR_VIEW = { width: 2160, height: 1266 };

/** The end of the headline's last line, in frame coordinates. */
async function headlineEnd(frame, uid) {
    return frame.evaluate((id) => {
        const editable = document.querySelector(`ve-editable-text[uid="${id}"][field="header"]`);
        if (!editable) return null;
        let last = null;
        const walk = (root) => {
            for (const child of root.childNodes) {
                if (child.nodeType === 3 && child.textContent.trim() !== '') last = child;
                if (child.nodeType === 1) {
                    if (child.shadowRoot) walk(child.shadowRoot);
                    walk(child);
                }
            }
        };
        walk(editable.shadowRoot ?? editable);
        if (!editable.shadowRoot) walk(editable);
        const box = editable.getBoundingClientRect();
        if (!last) return { x: box.right - 20, y: box.bottom - box.height * 0.3, box };
        const range = document.createRange();
        const text = last.textContent.replace(/\s+$/, '');
        range.setStart(last, Math.max(0, text.length - 1));
        range.setEnd(last, text.length);
        const r = range.getBoundingClientRect();
        return { x: r.right - 2, y: r.top + r.height * 0.55, box: { x: box.x, y: box.y, w: box.width, h: box.height } };
    }, uid);
}

async function editorType(browser, only) {
    for (const edit of EDITS.filter((e) => !only || only.includes(e.name) || only.includes(e.slug))) {
        const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: EDITOR_VIEW, storageState: labState() });
        const held = await guardWrites(context);
        const page = await context.newPage();
        const frame = await openEditor(page, edit.pageId);
        const box = await frameBox(frame);
        if (edit.top != null) {
            await frame.evaluate(({ id, top }) => {
                const editable = document.querySelector(`ve-editable-text[uid="${id}"][field="header"]`);
                window.scrollTo({ top: editable.getBoundingClientRect().top + window.scrollY - top, behavior: 'instant' });
            }, { id: edit.uid, top: edit.top });
            await sleep(2500);
        }
        const end = await headlineEnd(frame, edit.uid);
        if (!end) throw new Error(`No editable headline ${edit.uid} on page ${edit.pageId}`);
        const crop = { x: Math.round(box.x), y: Math.round(box.y), width: 1920, height: 1080 };
        const point = { x: box.x + end.x, y: box.y + end.y };
        const rest = { x: box.x + 1920 * 0.82, y: box.y + 1080 * 0.86 };
        await page.mouse.move(rest.x, rest.y);
        await screencast(page, edit.name, async (rec) => {
            await rec.move(rest.x, rest.y);
            await sleep(600);
            await glide(rec, rest, point, 1000);
            await sleep(200);
            rec.mark('click');
            await rec.click(point.x, point.y);
            // The click lands on the right half of the last character, so the
            // caret already sits at the end (End would scroll the document
            // whenever the editor has not taken focus yet).
            await sleep(650);
            rec.mark('type');
            for (const character of edit.words) {
                await page.keyboard.type(character);
                await sleep(85 + (character === ' ' ? 60 : 0));
            }
            rec.mark('typed');
            // The pointer drifts off the text, the edit stays (unsaved).
            await glide(rec, point, { x: point.x + 160, y: point.y + 120 }, 700);
            await sleep(1300);
        }, { crop, extra: { pageId: edit.pageId, slug: edit.slug } });
        console.log(held.length ? held.join('\n') : 'no write requests');
        await context.close();
    }
}

/**
 * The element library on the pilot template: open "+", look at two of the
 * site's own elements in the docked preview, drag one onto the page. The save
 * the drop sends is answered locally (nothing is stored) and the edit frame's
 * reload is answered with 204, so the page stays as it is; the element then
 * lands where it was dropped as the library's own preview renders it (the
 * same demo record the drop would copy), with the theme's reveal motion.
 */
const LIBRARY = { name: 've-library', slug: 'odera', pageId: 7000, afterUid: 161431, hover: ['itemlist', 'team'], drag: 'team' };

/** Every <ve-drop-zone> with a visible drop area, through the shadow roots. */
function dropZonesScript() {
    const zones = [];
    const visit = (root) => {
        root.querySelectorAll('ve-drop-zone').forEach((zone) => zones.push(zone));
        root.querySelectorAll('*').forEach((el) => { if (el.shadowRoot) visit(el.shadowRoot); });
    };
    visit(document);
    return zones.map((zone) => {
        const area = zone.shadowRoot?.querySelector('.dropArea.visible');
        const r = area?.getBoundingClientRect();
        return r ? { x: r.left + r.width / 2, y: r.top + r.height / 2, w: r.width, h: r.height, target: zone.target, colPos: zone.colPos } : null;
    }).filter(Boolean);
}

async function editorLibrary(browser) {
    const L = LIBRARY;
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: EDITOR_VIEW, storageState: labState() });
    let dropped = false;
    const held = await guardWrites(context);
    // After the drop the editor reloads its frames: keep the current document.
    await context.route(/[?&]editMode=1/, async (route) => {
        if (dropped && route.request().resourceType() === 'document') {
            held.push(`hold reload ${route.request().url()}`);
            return route.fulfill({ status: 204, body: '' });
        }
        return route.fallback();
    });
    const page = await context.newPage();
    const frame = await openEditor(page, L.pageId);
    const box = await frameBox(frame);
    const crop = { x: Math.round(box.x), y: Math.round(box.y), width: 1920, height: 1080 };
    const at = (x, y) => ({ x: box.x + x, y: box.y + y });

    // The catalog, and every preview warmed, so the recording does not wait on the lab.
    const catalog = await frame.evaluate(async () => {
        const response = await fetch(window.location.pathname + '?elementLibrary=1', { headers: { 'X-Request-Token': window.veInfo.token } });
        return response.json();
    });
    const items = catalog.elements ?? [];
    if (!items.length) throw new Error(`The element library of page ${L.pageId} is empty: ${JSON.stringify(catalog).slice(0, 200)}`);
    const pick = (key) => items.find((item) => item.cType === `webcon_templates_${key}`) ?? items[0];
    await frame.evaluate(async (urls) => { await Promise.all(urls.map((url) => fetch(url).then((r) => r.text()).catch(() => ''))); }, items.map((item) => item.previewUrl).filter(Boolean));
    console.log(`library: ${items.length} elements: ${items.map((item) => item.cType.replace('webcon_templates_', '')).join(', ')}`);

    // The page around the element the new one goes after, a little above the middle.
    await frame.evaluate((uid) => {
        const element = document.querySelector(`ve-content-element[uid="${uid}"]`) ?? document.querySelector(`[uid="${uid}"]`)?.closest('ve-content-element') ?? document.querySelector(`#c${uid}`);
        const r = element.getBoundingClientRect();
        window.scrollTo({ top: r.bottom + window.scrollY - 430, behavior: 'instant' });
    }, L.afterUid);
    await sleep(2500);

    const fab = await frame.evaluate(() => { const r = document.querySelector('ve-element-library-button').shadowRoot.querySelector('button').getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
    const rest = at(1920 * 0.7, 1080 * 0.78);
    await page.mouse.move(rest.x, rest.y);
    const rowCenter = (cType) => frame.evaluate((type) => {
        const panel = document.querySelector('ve-element-library')?.shadowRoot;
        const row = panel?.querySelector(`[data-ctype="${type}"]`);
        if (!row) return null;
        row.scrollIntoView({ block: 'nearest' });
        const r = row.getBoundingClientRect();
        return { x: r.left + r.width * 0.45, y: r.top + r.height / 2 };
    }, cType);
    // The docked preview marks its stage `loaded` once the element is sized in.
    // (the class stays from the previous element, so the frame's document must be the new one).
    const dockLoaded = (previewUrl) => frame.evaluate((url) => {
        const panel = document.querySelector('ve-element-library')?.shadowRoot;
        const iframe = panel?.querySelector('iframe.previewFrame');
        const want = new URL(url, location.href).href;
        return !!iframe && iframe.contentDocument?.URL === want && iframe.contentDocument.readyState === 'complete' && !!panel.querySelector('.previewStage.loaded');
    }, previewUrl).catch(() => false);
    const dragHandle = () => frame.evaluate(() => {
        const panel = document.querySelector('ve-element-library')?.shadowRoot;
        const handle = panel?.querySelector('.previewDrag');
        if (!handle) return null;
        const r = handle.getBoundingClientRect();
        return { x: r.left + Math.min(150, r.width / 2), y: r.top + r.height / 2 };
    });

    // The element that will land, fetched now so the landing does not wait on the lab.
    await frame.evaluate(async (url) => { window.__filmLanding = await (await fetch(url)).text(); }, pick(L.drag).previewUrl);
    // The backend's own notifications sit outside the editor; keep them out of the picture.
    await page.addStyleTag({ content: '#alert-container, typo3-notification-message { display: none !important; }' });
    let landing = null;
    await screencast(page, L.name, async (rec) => {
        await rec.move(rest.x, rest.y);
        await sleep(500);
        const fabAt = at(fab.x, fab.y);
        await glide(rec, rest, fabAt, 900);
        await sleep(150);
        rec.mark('open');
        await rec.click(fabAt.x, fabAt.y);
        for (let i = 0; i < 120 && !(await frame.evaluate(() => (document.querySelector('ve-element-library')?.shadowRoot?.querySelectorAll('[data-ctype]').length ?? 0) > 0)); i++) await sleep(100);
        await sleep(500);
        rec.mark('loaded');
        let from = fabAt;
        for (const [n, key] of L.hover.entries()) {
            const row = await rowCenter(pick(key).cType);
            const to = at(row.x, row.y);
            await glide(rec, from, to, 650);
            from = to;
            rec.mark(`hover${n + 1}`);
            for (let i = 0; i < 300 && !(await dockLoaded(pick(key).previewUrl)); i++) await sleep(100);
            await sleep(700);
            rec.mark(`shown${n + 1}`);
            await sleep(1400);
        }
        // Pick it up by the docked preview's own drag handle ("drag onto the
        // page"): a pointer drag, so the panel slides away and the drop zones
        // appear, as for an editor.
        const card = pick(L.drag);
        const handle = await dragHandle();
        if (!handle) throw new Error('No drag handle in the docked preview.');
        const grab = at(handle.x, handle.y);
        await glide(rec, from, grab, 600);
        await sleep(250);
        rec.mark('drag');
        await rec.down();
        let point = grab;
        let zones = [];
        for (let i = 0; i < 14 && !zones.length; i++) {
            const next = { x: grab.x + (at(960, 0).x - grab.x) * Math.min(1, (i + 1) / 6), y: grab.y + (at(0, 420).y - grab.y) * Math.min(1, (i + 1) / 6) };
            await glide(rec, point, next, 140);
            point = next;
            zones = await frame.evaluate(dropZonesScript);
        }
        if (!zones.length) throw new Error('No drop zone appeared during the drag.');
        const zone = zones.reduce((best, z) => (Math.abs(z.y - 430) < Math.abs(best.y - 430) ? z : best));
        const target = at(zone.x, zone.y);
        await glide(rec, point, target, 1000);
        await sleep(450);
        rec.mark('drop');
        dropped = true;
        await rec.up();
        await sleep(60);
        // After a drop the editor reloads its frame, which closes the panel;
        // the reload is held, so close it the way the reload would.
        await frame.evaluate(() => document.querySelector('ve-element-library')?.closePanel?.());
        await sleep(400);
        // The element arrives where it was dropped, as the library renders it.
        landing = await frame.evaluate(async ({ previewUrl, target, afterUid }) => {
            const html = window.__filmLanding ?? await (await fetch(previewUrl)).text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            doc.querySelectorAll('script, noscript').forEach((node) => node.remove());
            const holder = document.createElement('div');
            holder.className = 'film-landed';
            holder.innerHTML = (doc.querySelector('main') ?? doc.body).innerHTML;
            const find = (id) => document.querySelector(`ve-content-element[uid="${id}"]`) ?? document.querySelector(`[uid="${id}"]`)?.closest('ve-content-element') ?? document.querySelector(`#c${id}`);
            const uid = Number(target) < 0 ? Math.abs(Number(target)) : afterUid;
            const after = find(uid) ?? find(afterUid);
            after.after(holder);
            const reveal = [...holder.querySelectorAll('[data-tpl-reveal]')];
            reveal.forEach((node) => node.setAttribute('data-tpl-reveal-state', 'out'));
            holder.animate([{ opacity: 0, transform: 'translateY(24px)' }, { opacity: 1, transform: 'none' }], { duration: 700, easing: 'cubic-bezier(0.23, 1, 0.32, 1)' });
            await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
            reveal.forEach((node, i) => setTimeout(() => node.setAttribute('data-tpl-reveal-state', 'in'), 120 + i * 90));
            const r = holder.getBoundingClientRect();
            return { top: r.top, height: r.height, uid, html: holder.innerHTML.length };
        }, { previewUrl: card.previewUrl, target: zone.target, afterUid: L.afterUid });
        rec.mark('landed');
        await glide(rec, target, { x: target.x + 260, y: target.y + 200 }, 800);
        await sleep(600);
        await frame.evaluate((top) => window.scrollBy({ top: Math.max(0, top - 220), behavior: 'smooth' }), landing.top);
        await sleep(2600);
    }, { crop, extra: { pageId: L.pageId, slug: L.slug, items: items.length, dragged: card(L), landing: null } });
    console.log(`landed: ${JSON.stringify(landing)}`);
    console.log(held.join('\n'));
    await context.close();

    function card(lib) { return pick(lib.drag).cType; }
}

/** Small copies: 960 px frames of the home clips (the grid tiles), 360 px page thumbnails (the wall). */
function derive() {
    for (const name of readdirSync(FOOTAGE).filter((entry) => /^home-[a-z-]+$/.test(entry) && !entry.endsWith('-small'))) {
        const small = join(FOOTAGE, `${name}-small`);
        rmSync(small, { recursive: true, force: true });
        mkdirSync(small, { recursive: true });
        spawnSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', '-i', join(FOOTAGE, name, '%04d.jpg'), '-vf', 'scale=960:-2:flags=lanczos', '-q:v', '3', '-start_number', '0', join(small, '%04d.jpg')], { stdio: 'inherit' });
        console.log(`${name}-small: ${readdirSync(small).length} frames`);
    }
    const pages = join(FOOTAGE, 'pages');
    if (existsSync(pages)) {
        const small = join(FOOTAGE, 'pages-small');
        mkdirSync(small, { recursive: true });
        for (const file of readdirSync(pages).filter((entry) => entry.endsWith('.jpg'))) {
            spawnSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', '-i', join(pages, file), '-vf', 'scale=360:225:flags=lanczos', '-q:v', '4', join(small, file)]);
        }
        console.log(`pages-small: ${readdirSync(small).length} thumbnails`);
    }
}

/** Archived clips back to numbered frames (render-film.mjs reads frames). */
function unpack() {
    for (const file of readdirSync(FOOTAGE).filter((entry) => entry.endsWith('.mp4'))) {
        const name = file.replace(/\.mp4$/, '');
        const dir = join(FOOTAGE, name);
        mkdirSync(dir, { recursive: true });
        const pattern = /^pages/.test(name) ? '%03d.jpg' : '%04d.jpg';
        spawnSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', '-i', join(FOOTAGE, file), '-q:v', '2', '-start_number', '0', join(dir, pattern)], { stdio: 'inherit' });
        console.log(`${name}: ${readdirSync(dir).length} frames`);
    }
}

async function archive() {
    for (const name of readdirSync(FOOTAGE).filter((entry) => !entry.includes('.'))) {
        const dir = join(FOOTAGE, name);
        // Page thumbnails stay as they are (small, and not a clip).
        if (!existsSync(join(dir, '0000.jpg'))) continue;
        const pattern = '%04d.jpg';
        spawnSync('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', '-framerate', String(FPS), '-i', join(dir, pattern), '-c:v', 'libx264', '-crf', '14', '-preset', 'slow', '-pix_fmt', 'yuv420p', join(FOOTAGE, `${name}.mp4`)], { stdio: 'inherit' });
        rmSync(dir, { recursive: true, force: true });
        console.log(`${name}.mp4`);
    }
}

mkdirSync(FOOTAGE, { recursive: true });
const browser = await chromium.launch();
try {
    const sites = argument('sites');
    if (sites !== undefined) {
        const wanted = sites ? sites.split(',') : null;
        for (const clip of CLIPS.filter((c) => !wanted || wanted.includes(c.slug) || wanted.includes(c.name))) {
            await captureClip(browser, clip);
        }
    }
    if (argument('pages') !== undefined) await capturePages(browser);
    const editor = argument('editor');
    if (editor === 'type') await editorType(browser, argument('only')?.split(','));
    if (editor === 'library') await editorLibrary(browser);
    if (argument('derive') !== undefined) derive();
    if (argument('archive') !== undefined) await archive();
    if (argument('unpack') !== undefined) unpack();
} finally {
    await browser.close();
}
