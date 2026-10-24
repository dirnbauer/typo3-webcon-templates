import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const JS = new URL('../../Resources/Public/Js/', import.meta.url);
const MODULES = new URL('modules/', JS);
const files = [
    ...['boot.js', 'theme-boot.js'].map((name) => new URL(name, JS)),
    ...readdirSync(MODULES).filter((name) => name.endsWith('.js')).sort().map((name) => new URL(name, MODULES)),
];
const LIMIT = 1024;
const THEMES = new URL('../Themes/', JS);
// Theme modules (Resources/Public/Themes/<Theme>/Js/*.js) keep the same per-file limit.
for (const theme of readdirSync(THEMES, { withFileTypes: true }).filter((entry) => entry.isDirectory())) {
    const dir = new URL(`${theme.name}/Js/`, THEMES);
    let names = [];
    try {
        names = readdirSync(dir).filter((name) => name.endsWith('.js')).sort();
    } catch {
        continue;
    }
    files.push(...names.map((name) => new URL(name, dir)));
}

test('every shipped runtime file is at most 1 KB gzip (as served, comments included)', () => {
    const report = files.map((url) => [url.pathname.split('/Public/')[1], gzipSync(readFileSync(url), { level: 9 }).length]);
    const over = report.filter(([, size]) => size > LIMIT);
    assert.deepEqual(over, [], 'gzip sizes: ' + report.map(([name, size]) => `${name} ${size}`).join(', '));
});

test('modules follow the runtime contract', async () => {
    for (const url of files.filter((u) => u.pathname.includes('/modules/'))) {
        const source = readFileSync(url, 'utf8');
        const name = url.pathname.split('/').pop();
        assert.match(source, /^\/\*/, `${name}: starts with a header comment`);
        assert.doesNotMatch(source, /\binnerHTML\b|\beval\(|new Function\(|document\.write/, `${name}: no HTML injection or eval`);
        assert.doesNotMatch(source, /[^\x00-\x7F]/, `${name}: ASCII only`);
        if (name !== 'icu.js') {
            assert.match(source, /export function init\(root = document\)/, `${name}: exports init(root = document)`);
            assert.match(source, /new WeakSet\(\)/, `${name}: idempotent (WeakSet of bound nodes)`);
        }
        if (/localStorage/.test(source)) {
            assert.match(source, /try \{[\s\S]*localStorage[\s\S]*\} catch/, `${name}: storage access is guarded`);
        }
    }
});

test('module names are valid data-tpl-modules tokens', () => {
    for (const name of readdirSync(MODULES).filter((n) => n.endsWith('.js'))) {
        assert.match(name, /^[a-z][a-z0-9-]*\.js$/, name);
    }
});

// Per-site budget: boot.js + every module a site lists (+ their static imports, + theme-boot.js
// for "theme"). Module lists are found wherever a theme declares them: data-tpl-modules="…" in
// TypoScript/Fluid, or a jsModules site setting (quoted or plain YAML). Only tokens boot.js
// would load count (its own NAME pattern, read from boot.js), so prose such as the "…" or the
// "|" of a TypoScript wrap in a comment or a wrap is not a module.
const EXTENSION = new URL('../../', import.meta.url);
const NAME = new RegExp(readFileSync(new URL('boot.js', JS), 'utf8').match(/const NAME = \/(.+)\/;/)[1]);
const LIST = /data-tpl-modules\s*=\s*\\?"([^"\\{}]+)\\?"|jsModules:[ \t]*(?:'([^']*)'|"([^"]*)"|([^\s'"#][^\n#]*))/g;

export function moduleLists(source) {
    return [...source.matchAll(LIST)]
        .map((m) => (m[1] ?? m[2] ?? m[3] ?? m[4] ?? '').trim().split(/\s+/).filter((name) => NAME.test(name)))
        .filter((names) => names.length > 0);
}

const SITE_LIMIT = 6 * 1024;
const gz = (url) => gzipSync(readFileSync(url), { level: 9 }).length;

function textFiles(dir) {
    let out = [];
    let entries = [];
    try {
        entries = readdirSync(dir, { withFileTypes: true });
    } catch {
        return out;
    }
    for (const entry of entries) {
        const url = new URL(entry.name + (entry.isDirectory() ? '/' : ''), dir);
        if (entry.isDirectory()) out = out.concat(textFiles(url));
        else if (/\.(html|typoscript|tsconfig|yaml|yml)$/.test(entry.name)) out.push(url);
    }
    return out;
}

export function siteBundle(names) {
    const seen = new Set();
    const visit = (url) => {
        if (seen.has(url.href)) return;
        seen.add(url.href);
        for (const [, path] of readFileSync(url, 'utf8').matchAll(/^import[^'"]*['"](\.[^'"]+)['"]/gm)) visit(new URL(path, url));
    };
    visit(new URL('boot.js', JS));
    for (const name of names) {
        const [theme, file] = name.includes('/') ? name.split('/') : [null, name];
        visit(theme ? new URL(`../Themes/${theme}/Js/${file}.js`, JS) : new URL(`${file}.js`, MODULES));
        if (name === 'theme') visit(new URL('theme-boot.js', JS));
    }
    return [...seen].reduce((sum, href) => sum + gz(new URL(href)), 0);
}

test('every declared module list stays within the per-site budget', () => {
    const declared = [];
    for (const dir of ['Configuration/', 'Resources/Private/']) {
        for (const url of textFiles(new URL(dir, EXTENSION))) {
            const source = readFileSync(url, 'utf8');
            for (const names of moduleLists(source)) {
                declared.push([url.pathname.split('/webcon_templates/').pop(), names]);
            }
        }
    }
    const over = declared.map(([file, names]) => [file, names.join(' '), siteBundle(names)]).filter(([, , size]) => size > SITE_LIMIT);
    assert.deepEqual(over, [], `site bundles over ${SITE_LIMIT} B gzip`);
});

test('siteBundle counts boot, the modules and their static imports once', () => {
    // The heaviest set planned in Build/Research/synthesis.json (Quiet Pages).
    const quietPages = siteBundle(['filter', 'lightbox', 'theme', 'copy', 'share']);
    const parts = ['boot.js', 'theme-boot.js'].map((n) => gz(new URL(n, JS)))
        .concat(['filter', 'icu', 'lightbox', 'theme', 'copy', 'share'].map((n) => gz(new URL(`${n}.js`, MODULES))));
    assert.equal(quietPages, parts.reduce((a, b) => a + b, 0));
    assert.ok(quietPages <= SITE_LIMIT, `the heaviest planned set (Quiet Pages) is ${quietPages} B`);
});

test('module lists are read the way boot.js reads them', () => {
    assert.deepEqual(moduleLists(`webconTemplates.jsModules: 'menu reveal Odera/hotspots'`), [['menu', 'reveal', 'Odera/hotspots']]);
    assert.deepEqual(moduleLists('webconTemplates.jsModules: menu slider # comment'), [['menu', 'slider']]);
    assert.deepEqual(moduleLists('webconTemplates.jsModules:\n    type: string'), []);
    assert.deepEqual(moduleLists('# <body data-tpl-modules="menu reveal …">'), [['menu', 'reveal']]);
    assert.deepEqual(moduleLists('noTrimWrap = | data-tpl-modules="|"|'), []);
});
