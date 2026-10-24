#!/usr/bin/env node
// Theme CSS build (contract §9): `npm run build:css -- <slug>|--all [--check]`.
//
// Writes Resources/Public/Themes/<Theme>/Css/theme.css from the sources in
// Resources/Private/Themes/<Theme>/Css/, in this order:
//   1. tailwind.css compiled by @tailwindcss/cli   (Tailwind themes only: the file exists)
//   2. upstream.generated.css                       (written by webcon-templates:import --filter=css)
//   3. every other *.css, sorted by name
//   4. overrides.css                                (hand fixes, unlayered, last)
// Each part is prefixed with a `/* <name> */` line and parts are joined by a blank
// line, exactly like Webconsulting\WebconTemplates\Importer\Filter\CssFilter::concatenate(),
// so a plain theme gets the same bytes from the importer and from this script.
//
// tailwind.css uses `source(none)` + explicit `@source` over the theme's Fluid
// files and its site JSON (the css filter writes it), so only classes the
// TYPO3 templates and seeded content use are generated.
//
// --check: build in memory and exit 1 when a theme.css is stale (CI drift gate).

import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const EXT_ROOT = path.resolve(HERE, '..', '..');
const TEMPLATES = path.join(EXT_ROOT, 'Build', 'Templates');
const TAILWIND = path.join(EXT_ROOT, 'node_modules', '.bin', process.platform === 'win32' ? 'tailwindcss.cmd' : 'tailwindcss');

function fail(message) {
    console.error(message);
    process.exit(2);
}

function themeOf(slug) {
    const file = path.join(TEMPLATES, slug, 'upstream.json');
    if (!fs.existsSync(file)) fail(`Unknown template "${slug}": ${path.relative(EXT_ROOT, file)} not found.`);
    const theme = JSON.parse(fs.readFileSync(file, 'utf8')).theme;
    if (!/^[A-Z][A-Za-z0-9]*$/.test(theme ?? '')) fail(`${slug}: upstream.json has no UpperCamel theme.`);
    return theme;
}

function read(file) {
    return fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null;
}

function concatenate(parts) {
    const out = [];
    for (const [name, css] of parts) {
        if (css === null || css.trim() === '') continue;
        out.push(`/* ${name} */\n${css.replace(/\s+$/, '')}\n`);
    }
    return out.join('\n');
}

function compileTailwind(entry) {
    if (!fs.existsSync(TAILWIND)) fail(`@tailwindcss/cli is missing: run \`npm install\` in ${path.relative(process.cwd(), EXT_ROOT) || '.'} (host only).`);
    const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'webcon-css-'));
    const out = path.join(tmp, 'tailwind.css');
    const res = spawnSync(TAILWIND, ['-i', entry, '-o', out], { cwd: EXT_ROOT, encoding: 'utf8' });
    if (res.status !== 0) {
        fs.rmSync(tmp, { recursive: true, force: true });
        fail(`tailwindcss failed for ${path.relative(EXT_ROOT, entry)}:\n${res.stderr || res.stdout}`);
    }
    const css = fs.readFileSync(out, 'utf8');
    fs.rmSync(tmp, { recursive: true, force: true });
    return css;
}

function build(slug) {
    const theme = themeOf(slug);
    const sourceDir = path.join(EXT_ROOT, 'Resources', 'Private', 'Themes', theme, 'Css');
    const target = path.join(EXT_ROOT, 'Resources', 'Public', 'Themes', theme, 'Css', 'theme.css');
    const generated = read(path.join(sourceDir, 'upstream.generated.css'));
    if (generated === null) {
        return { slug, target, css: null, note: `no ${path.relative(EXT_ROOT, sourceDir)}/upstream.generated.css yet (run ddev typo3 webcon-templates:import ${slug} --filter=css)` };
    }
    const parts = [];
    const entry = path.join(sourceDir, 'tailwind.css');
    const tailwind = fs.existsSync(entry);
    if (tailwind) {
        const version = JSON.parse(fs.readFileSync(path.join(EXT_ROOT, 'node_modules', 'tailwindcss', 'package.json'), 'utf8')).version;
        parts.push([`tailwind.css (compiled by tailwindcss ${version})`, compileTailwind(entry)]);
    }
    parts.push(['upstream.generated.css', generated]);
    const others = fs.existsSync(sourceDir)
        ? fs.readdirSync(sourceDir).filter((f) => f.endsWith('.css') && !['upstream.generated.css', 'tailwind.css', 'overrides.css'].includes(f)).sort()
        : [];
    for (const f of others) parts.push([f, read(path.join(sourceDir, f))]);
    parts.push(['overrides.css', read(path.join(sourceDir, 'overrides.css'))]);
    return { slug, target, css: concatenate(parts), tailwind };
}

function main() {
    const args = process.argv.slice(2);
    const check = args.includes('--check');
    const all = args.includes('--all');
    const slugs = all
        ? fs.readdirSync(TEMPLATES).filter((d) => fs.existsSync(path.join(TEMPLATES, d, 'upstream.json'))).sort()
        : args.filter((a) => !a.startsWith('--'));
    if (slugs.length === 0) fail('Usage: npm run build:css -- <slug>|--all [--check]');

    let stale = 0;
    for (const slug of slugs) {
        const result = build(slug);
        const rel = path.relative(EXT_ROOT, result.target);
        if (result.css === null) {
            console.log(`skip  ${slug}: ${result.note}`);
            continue;
        }
        const current = read(result.target);
        const kb = (Buffer.byteLength(result.css) / 1024).toFixed(1);
        if (check) {
            if (current !== result.css) {
                stale++;
                console.log(`STALE ${rel} (rebuild with npm run build:css -- ${slug})`);
            } else {
                console.log(`ok    ${rel}`);
            }
            continue;
        }
        if (current === result.css) {
            console.log(`same  ${rel} (${kb} KB${result.tailwind ? ', tailwind' : ''})`);
            continue;
        }
        fs.mkdirSync(path.dirname(result.target), { recursive: true });
        fs.writeFileSync(result.target, result.css);
        console.log(`wrote ${rel} (${kb} KB${result.tailwind ? ', tailwind' : ''})`);
    }
    process.exit(stale > 0 ? 1 : 0);
}

main();
