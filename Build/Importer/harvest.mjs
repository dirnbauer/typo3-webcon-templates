#!/usr/bin/env node
// webcon_templates harvester (contract §6, step 1).
//
//   node Build/Importer/harvest.mjs <slug>|--all [--date=YYYY-MM-DD] [--no-fetch] [--skip-build] [--verbose]
//
// Clones the pinned upstream of Build/Templates/<slug>/upstream.json into
// ~/.cache/webcon-templates/<slug>/src (outside the lab tree and Mutagen), builds
// Astro projects in a throwaway `docker run --rm` container that mounts nothing
// but that checkout, and copies the built HTML, CSS, fonts, images and content
// files into Build/Templates/<slug>/snapshot/. JavaScript bundles are never
// copied; their names land in snapshot/scripts.json.
//
// Writes upstream.lock.json (sorted keys, no clock: the harvest date comes from
// --date or the previous lock) and LICENSE.upstream.
//
// Dependencies: node built-ins, git, docker. Nothing else.

import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import zlib from 'node:zlib';

const HARVESTER_VERSION = '1.0.0';
const HERE = path.dirname(fileURLToPath(import.meta.url));
const EXT_ROOT = path.resolve(HERE, '..', '..');
const TEMPLATES_DIR = path.join(EXT_ROOT, 'Build', 'Templates');
const CACHE_ROOT = process.env.WEBCON_TEMPLATES_CACHE ?? path.join(os.homedir(), '.cache', 'webcon-templates');
const DEFAULT_IMAGE = 'node:22';

const IMAGE_EXT = new Set(['.webp', '.jpg', '.jpeg', '.png', '.gif', '.svg', '.avif', '.ico']);
const FONT_EXT = new Set(['.woff2', '.woff', '.ttf', '.otf']);
const CSS_EXT = new Set(['.css']);
const SCRIPT_EXT = new Set(['.js', '.mjs', '.cjs']);
const CONTENT_EXT = new Set(['.md', '.mdx', '.json', '.yaml', '.yml', '.ts', '.txt', '.astro', '.css']);
const MEDIA_SKIP_EXT = new Set(['.mp4', '.webm', '.mov', '.mp3', '.lottie']);

// ---------------------------------------------------------------- CLI

function parseArgs(argv) {
    const opts = { slugs: [], all: false, date: null, fetch: true, build: true, verbose: false };
    for (const arg of argv) {
        if (arg === '--all') opts.all = true;
        else if (arg.startsWith('--date=')) opts.date = arg.slice(7);
        else if (arg === '--no-fetch') opts.fetch = false;
        else if (arg === '--skip-build') opts.build = false;
        else if (arg === '--verbose' || arg === '-v') opts.verbose = true;
        else if (arg === '--help' || arg === '-h') opts.help = true;
        else if (arg.startsWith('-')) fail(`Unknown option ${arg}`);
        else opts.slugs.push(arg);
    }
    if (opts.date !== null && !/^\d{4}-\d{2}-\d{2}$/.test(opts.date)) fail('--date must be YYYY-MM-DD');
    return opts;
}

function usage() {
    console.log(`Usage: node Build/Importer/harvest.mjs <slug>|--all [--date=YYYY-MM-DD] [--no-fetch] [--skip-build] [--verbose]

  --date=YYYY-MM-DD  harvest date written to upstream.lock.json (required on the first
                     harvest; later runs keep the previous date while the commit is unchanged)
  --no-fetch         reuse the cached checkout and downloads (offline)
  --skip-build       reuse the existing build output in the cache (re-collect only)`);
}

class HarvestError extends Error {}

function fail(message) {
    throw new HarvestError(message);
}

let VERBOSE = false;
function log(...parts) {
    console.log(...parts);
}
function debug(...parts) {
    if (VERBOSE) console.log('  ·', ...parts);
}

// ---------------------------------------------------------------- helpers

function run(cmd, args, options = {}) {
    debug([cmd, ...args].join(' '));
    const res = spawnSync(cmd, args, {
        encoding: 'utf8',
        maxBuffer: 256 * 1024 * 1024,
        stdio: options.inherit ? 'inherit' : ['ignore', 'pipe', 'pipe'],
        cwd: options.cwd,
        env: { ...process.env, ...(options.env ?? {}) },
    });
    if (res.error) fail(`${cmd} failed to start: ${res.error.message}`);
    if (res.status !== 0 && !options.allowFailure) {
        const tail = (res.stderr || res.stdout || '').split('\n').slice(-40).join('\n');
        fail(`${cmd} ${args.slice(0, 3).join(' ')} … exited with ${res.status}\n${tail}`);
    }
    return { status: res.status, stdout: res.stdout ?? '', stderr: res.stderr ?? '' };
}

function sha256(buffer) {
    return createHash('sha256').update(buffer).digest('hex');
}

function sortKeys(value) {
    if (Array.isArray(value)) return value.map(sortKeys);
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.keys(value).sort().map((k) => [k, sortKeys(value[k])]));
    }
    return value;
}

function writeJson(file, data) {
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, JSON.stringify(sortKeys(data), null, 2) + '\n');
}

function readJson(file) {
    return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function rmrf(dir) {
    fs.rmSync(dir, { recursive: true, force: true });
}

function copyFile(from, to) {
    fs.mkdirSync(path.dirname(to), { recursive: true });
    fs.copyFileSync(from, to);
}

function listFiles(dir, base = dir) {
    const out = [];
    if (!fs.existsSync(dir)) return out;
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            if (entry.name === 'node_modules' || entry.name === '.git') continue;
            out.push(...listFiles(full, base));
        } else if (entry.isFile()) {
            out.push(path.relative(base, full).split(path.sep).join('/'));
        }
    }
    return out.sort();
}

// Minimal glob: `**` spans directories, `*` stays inside one segment, `?` one char.
function globToRegExp(glob) {
    let re = '';
    for (let i = 0; i < glob.length; i++) {
        const c = glob[i];
        if (c === '*') {
            if (glob[i + 1] === '*') {
                re += '.*';
                i++;
                if (glob[i + 1] === '/') i++;
            } else {
                re += '[^/]*';
            }
        } else if (c === '?') {
            re += '[^/]';
        } else if ('\\^$+.()|{}[]'.includes(c)) {
            re += '\\' + c;
        } else {
            re += c;
        }
    }
    return new RegExp('^' + re + '$');
}

function matchesAny(file, globs) {
    return globs.some((g) => globToRegExp(g).test(file));
}

function decodeEntities(value) {
    return value
        .replace(/&amp;/g, '&')
        .replace(/&quot;/g, '"')
        .replace(/&#39;|&#x27;/g, "'")
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>');
}

function extOf(p) {
    return path.extname(p.split('?')[0].split('#')[0]).toLowerCase();
}

function kindOf(p) {
    const ext = extOf(p);
    if (IMAGE_EXT.has(ext)) return 'image';
    if (FONT_EXT.has(ext)) return 'font';
    if (CSS_EXT.has(ext)) return 'css';
    if (SCRIPT_EXT.has(ext)) return 'script';
    if (MEDIA_SKIP_EXT.has(ext)) return 'media';
    if (ext === '.json') return 'json';
    return 'other';
}

// ---------------------------------------------------------------- zip (store + deflate)

function unzip(zipFile, targetDir) {
    const buf = fs.readFileSync(zipFile);
    let eocd = -1;
    for (let i = buf.length - 22; i >= Math.max(0, buf.length - 65557); i--) {
        if (buf.readUInt32LE(i) === 0x06054b50) {
            eocd = i;
            break;
        }
    }
    if (eocd < 0) fail(`${zipFile}: no end of central directory`);
    const count = buf.readUInt16LE(eocd + 10);
    let offset = buf.readUInt32LE(eocd + 16);
    const files = [];
    for (let n = 0; n < count; n++) {
        if (buf.readUInt32LE(offset) !== 0x02014b50) fail(`${zipFile}: bad central directory entry`);
        const method = buf.readUInt16LE(offset + 10);
        const compSize = buf.readUInt32LE(offset + 20);
        const nameLen = buf.readUInt16LE(offset + 28);
        const extraLen = buf.readUInt16LE(offset + 30);
        const commentLen = buf.readUInt16LE(offset + 32);
        const localOffset = buf.readUInt32LE(offset + 42);
        const name = buf.toString('utf8', offset + 46, offset + 46 + nameLen);
        offset += 46 + nameLen + extraLen + commentLen;
        if (name.endsWith('/') || name.startsWith('__MACOSX/') || path.basename(name) === '.DS_Store') continue;
        const normalised = path.posix.normalize(name);
        if (normalised.startsWith('../') || path.posix.isAbsolute(normalised)) fail(`${zipFile}: unsafe path ${name}`);
        if (buf.readUInt32LE(localOffset) !== 0x04034b50) fail(`${zipFile}: bad local header for ${name}`);
        const localName = buf.readUInt16LE(localOffset + 26);
        const localExtra = buf.readUInt16LE(localOffset + 28);
        const start = localOffset + 30 + localName + localExtra;
        const raw = buf.subarray(start, start + compSize);
        let data;
        if (method === 0) data = raw;
        else if (method === 8) data = zlib.inflateRawSync(raw);
        else fail(`${zipFile}: unsupported compression ${method} for ${name}`);
        const out = path.join(targetDir, normalised);
        fs.mkdirSync(path.dirname(out), { recursive: true });
        fs.writeFileSync(out, data);
        files.push(normalised);
    }
    return files.sort();
}

// ---------------------------------------------------------------- upstream definition

function loadUpstream(slug) {
    const file = path.join(TEMPLATES_DIR, slug, 'upstream.json');
    if (!fs.existsSync(file)) fail(`${file} not found`);
    const def = readJson(file);
    for (const key of ['slug', 'theme', 'family', 'repo', 'ref', 'commit', 'licence', 'outputDir', 'routes']) {
        if (!(key in def)) fail(`${file}: missing "${key}"`);
    }
    if (def.slug !== slug) fail(`${file}: slug "${def.slug}" does not match directory "${slug}"`);
    const families = ['formgong-html', 'xoco-astro', 'startfrom-astro', 'ondelva-astro', 'scintilla-astro'];
    if (!families.includes(def.family)) fail(`${file}: unknown family ${def.family}`);
    if (!/^[0-9a-f]{40}$/.test(def.commit)) fail(`${file}: "commit" must be the full 40-character SHA to pin`);
    def.build ??= null;
    def.content ??= [];
    def.licenceFiles ??= [];
    def.extras ??= [];
    def.exclude ??= [];
    return def;
}

// ---------------------------------------------------------------- fetch

function checkout(def, cacheDir, opts) {
    const src = path.join(cacheDir, 'src');
    if (!fs.existsSync(path.join(src, '.git'))) {
        if (!opts.fetch) fail(`${src} has no checkout; run without --no-fetch first`);
        fs.mkdirSync(cacheDir, { recursive: true });
        run('git', ['clone', '--quiet', '--no-checkout', def.repo, src]);
    } else if (opts.fetch) {
        run('git', ['-C', src, 'fetch', '--quiet', '--tags', '--force', 'origin']);
    }
    // The ref may be a tag, a branch or a SHA; the commit is the authority.
    const resolved = run('git', ['-C', src, 'rev-parse', `${def.commit}^{commit}`], { allowFailure: true });
    if (resolved.status !== 0) fail(`${def.slug}: pinned commit ${def.commit} is not in ${def.repo}`);
    const refSha = run('git', ['-C', src, 'rev-parse', `${def.ref}^{commit}`], { allowFailure: true });
    if (refSha.status !== 0) fail(`${def.slug}: ref ${def.ref} not found`);
    if (refSha.stdout.trim() !== def.commit) {
        fail(`${def.slug}: ref ${def.ref} resolves to ${refSha.stdout.trim()}, upstream.json pins ${def.commit}. Update the pin deliberately.`);
    }
    if (opts.build) {
        run('git', ['-C', src, 'checkout', '--quiet', '--force', '--detach', def.commit]);
        run('git', ['-C', src, 'clean', '-ffdxq']);
    } else {
        const head = run('git', ['-C', src, 'rev-parse', 'HEAD']).stdout.trim();
        if (head !== def.commit) fail(`${def.slug}: cached checkout is at ${head}; run without --skip-build`);
    }
    const commitDate = run('git', ['-C', src, 'show', '-s', '--format=%cI', def.commit]).stdout.trim();
    return { src, commit: def.commit, commitDate };
}

async function fetchExtras(def, cacheDir, opts) {
    const result = [];
    for (const extra of def.extras) {
        for (const key of ['name', 'url', 'sha256']) if (!extra[key]) fail(`${def.slug}: extra without "${key}"`);
        const dir = path.join(cacheDir, 'extras');
        const file = path.join(dir, path.basename(new URL(extra.url).pathname));
        let ok = fs.existsSync(file) && sha256(fs.readFileSync(file)) === extra.sha256;
        if (!ok) {
            if (!opts.fetch) fail(`${def.slug}: ${extra.url} not cached; run without --no-fetch`);
            log(`  download ${extra.url}`);
            const res = await fetch(extra.url, { redirect: 'follow' });
            if (!res.ok) fail(`${def.slug}: ${extra.url} → HTTP ${res.status}`);
            const bytes = Buffer.from(await res.arrayBuffer());
            const digest = sha256(bytes);
            if (digest !== extra.sha256) fail(`${def.slug}: ${extra.url} sha256 ${digest} does not match the pin ${extra.sha256}`);
            fs.mkdirSync(dir, { recursive: true });
            fs.writeFileSync(file, bytes);
        }
        const unpacked = path.join(dir, extra.name);
        rmrf(unpacked);
        const files = file.endsWith('.zip') ? unzip(file, unpacked) : [];
        result.push({ ...extra, file, unpacked, files });
    }
    return result;
}

// ---------------------------------------------------------------- build

function dockerBuild(def, src) {
    const build = def.build;
    const image = build.image ?? DEFAULT_IMAGE;
    const pull = run('docker', ['image', 'inspect', image, '--format', '{{index .RepoDigests 0}}'], { allowFailure: true });
    if (pull.status !== 0) run('docker', ['pull', '--quiet', image]);
    const digest = run('docker', ['image', 'inspect', image, '--format', '{{index .RepoDigests 0}}']).stdout.trim();

    const base = [
        'run', '--rm',
        '--cap-drop', 'ALL',
        '--security-opt', 'no-new-privileges',
        '-v', `${src}:/src`,
        '-w', '/src',
        '-e', 'CI=1',
        '-e', 'ASTRO_TELEMETRY_DISABLED=1',
        '-e', 'NEXT_TELEMETRY_DISABLED=1',
        '-e', 'npm_config_update_notifier=false',
        '-e', 'npm_config_fund=false',
        '-e', 'npm_config_audit=false',
        '-e', 'COREPACK_HOME=/src/.corepack',
        '-e', 'COREPACK_ENABLE_DOWNLOAD_PROMPT=0',
    ];
    for (const [k, v] of Object.entries(build.env ?? {})) base.push('-e', `${k}=${v}`);

    log(`  install  (${image}) ${build.install}`);
    const install = run('docker', [...base, image, 'sh', '-c', build.install]);
    debug(install.stdout.split('\n').slice(-5).join('\n'));

    const buildArgs = [...base];
    if (!build.network) buildArgs.splice(2, 0, '--network', 'none');
    log(`  build    (${build.network ? 'network on' : 'network off'}) ${build.command}`);
    const out = run('docker', [...buildArgs, image, 'sh', '-c', `${build.command} && node --version && npm --version`]);
    const lines = out.stdout.trim().split('\n');
    const npmVersion = lines.pop()?.trim() ?? '';
    const nodeVersion = lines.pop()?.trim() ?? '';
    return { image, digest, nodeVersion, npmVersion, log: out.stdout.split('\n').slice(-12).join('\n') };
}

function packageVersion(src, name) {
    const file = path.join(src, 'node_modules', ...name.split('/'), 'package.json');
    return fs.existsSync(file) ? readJson(file).version : null;
}

// ---------------------------------------------------------------- reference scanning

const TAG_RE = /<(img|source|link|script|video|audio|image|use|meta|iframe|input|object|embed|a)\b([^>]*)>/gi;
const ATTR_RE = /([^\s"'=<>\/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+)))?/g;

function parseAttrs(chunk) {
    const attrs = {};
    for (const m of chunk.matchAll(ATTR_RE)) {
        attrs[m[1].toLowerCase()] = decodeEntities(m[2] ?? m[3] ?? m[4] ?? '');
    }
    return attrs;
}

function srcsetCandidates(value) {
    return value
        .split(/,\s+(?=\S)/)
        .map((part) => part.trim())
        .filter(Boolean)
        .map((part) => {
            const [url, descriptor = '1x'] = part.split(/\s+/);
            const n = parseFloat(descriptor) || 1;
            return { url, weight: descriptor.endsWith('w') ? n : n * 10000 };
        });
}

function cssUrls(css) {
    const urls = [];
    for (const m of css.matchAll(/url\(\s*(?:"([^"]*)"|'([^']*)'|([^)"']*))\s*\)/gi)) {
        urls.push((m[1] ?? m[2] ?? m[3] ?? '').trim());
    }
    for (const m of css.matchAll(/@import\s+(?:"([^"]+)"|'([^']+)')/gi)) urls.push(m[1] ?? m[2]);
    return urls.filter((u) => u && !u.startsWith('data:') && !u.startsWith('#'));
}

function scanHtml(html) {
    const refs = [];
    const scripts = [];
    for (const m of html.matchAll(TAG_RE)) {
        const tag = m[1].toLowerCase();
        const a = parseAttrs(m[2]);
        const push = (url, role) => url && refs.push({ url, role, tag });
        if (tag === 'img' || tag === 'source' || tag === 'input') {
            push(a.src, 'image');
            if (a.srcset) {
                const cands = srcsetCandidates(a.srcset);
                const best = cands.reduce((x, y) => (y.weight > x.weight ? y : x), cands[0]);
                for (const c of cands) refs.push({ url: c.url, role: c === best ? 'image' : 'srcset-smaller', tag, aliasOf: c === best ? null : best.url });
            }
        } else if (tag === 'link') {
            const rel = (a.rel ?? '').toLowerCase();
            if (rel.includes('stylesheet')) push(a.href, 'css');
            else if (rel.includes('icon') || rel.includes('apple-touch')) push(a.href, 'icon');
            else if (rel.includes('modulepreload')) scripts.push({ kind: 'modulepreload', src: a.href });
            else if (rel.includes('preload')) push(a.href, a.as === 'font' ? 'font' : a.as === 'image' ? 'image' : 'preload');
            else if (rel.includes('preconnect') || rel.includes('dns-prefetch')) push(a.href, 'preconnect');
            else if (rel.includes('manifest')) push(a.href, 'manifest');
        } else if (tag === 'script') {
            if (a.src) scripts.push({ kind: 'external', src: a.src, type: a.type ?? '' });
        } else if (tag === 'video' || tag === 'audio') {
            push(a.poster, 'image');
            push(a.src, 'media');
        } else if (tag === 'image' || tag === 'use') {
            const href = a.href ?? a['xlink:href'];
            if (href && !href.startsWith('#')) push(href, 'image');
        } else if (tag === 'meta') {
            const prop = (a.property ?? a.name ?? '').toLowerCase();
            if (/^(og:image|twitter:image)/.test(prop)) push(a.content, 'meta-preview');
        } else if (tag === 'iframe' || tag === 'object' || tag === 'embed') {
            push(a.src ?? a.data, 'embed');
        }
        if (a.style) for (const u of cssUrls(a.style)) refs.push({ url: u, role: 'image', tag: 'style-attr' });
    }
    for (const m of html.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/gi)) {
        for (const u of cssUrls(m[1])) refs.push({ url: u, role: 'css-url', tag: 'style' });
    }
    for (const m of html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)) {
        const a = parseAttrs(m[1]);
        if (a.src) continue;
        const body = m[2];
        if (!body.trim()) continue;
        scripts.push({ kind: 'inline', type: a.type ?? '', bytes: Buffer.byteLength(body), sha256: sha256(body) });
    }
    const title = (html.match(/<title[^>]*>([\s\S]*?)<\/title>/i)?.[1] ?? '').trim();
    return { refs, scripts, title: decodeEntities(title) };
}

// Resolves a reference found on `fromPath` (a site path such as /about/) to a file
// below the output dir, or classifies it as external/anchor/data.
function resolveRef(url, fromPath, siteOrigins, base) {
    if (!url || url.startsWith('data:') || url.startsWith('#') || /^(mailto|tel|javascript|blob):/i.test(url)) {
        return { type: 'inline' };
    }
    let parsed;
    try {
        parsed = new URL(url, 'https://upstream.invalid' + fromPath);
    } catch {
        return { type: 'invalid' };
    }
    const own = parsed.origin === 'https://upstream.invalid' || siteOrigins.includes(parsed.origin);
    if (!own) return { type: 'external', url: parsed.href };
    let p = decodeURIComponent(parsed.pathname);
    if (base && base !== '/' && p.startsWith(base)) p = '/' + p.slice(base.length).replace(/^\/+/, '');
    return { type: 'local', path: p.replace(/^\/+/, '') };
}

function routeToFile(route) {
    let p = route.replace(/^\/+/, '');
    if (p === '' || p.endsWith('/')) p += 'index.html';
    return p;
}

function fileToRoute(file) {
    if (file === 'index.html') return '/';
    if (file.endsWith('/index.html')) return '/' + file.slice(0, -'index.html'.length);
    return '/' + file.replace(/\.html$/, '');
}

function existingFile(outDir, rel) {
    const candidates = [rel, rel + '.html', path.posix.join(rel, 'index.html')];
    for (const c of candidates) {
        const full = path.join(outDir, c);
        if (fs.existsSync(full) && fs.statSync(full).isFile()) return c;
    }
    return null;
}

// ---------------------------------------------------------------- collect

function collect(def, { src, extras }) {
    const templateDir = path.join(TEMPLATES_DIR, def.slug);
    const snapshot = path.join(templateDir, 'snapshot');
    rmrf(snapshot);
    fs.mkdirSync(snapshot, { recursive: true });

    const outDir = path.join(src, def.outputDir);
    if (!fs.existsSync(outDir)) fail(`${def.slug}: output dir ${def.outputDir} does not exist (did the build run?)`);
    const siteOrigins = (def.siteOrigins ?? []).map((o) => new URL(o).origin);
    const base = def.base ?? '/';

    // 1. Routes.
    const allHtml = listFiles(outDir).filter((f) => f.endsWith('.html'));
    const wanted = def.routes === 'all' ? { include: ['**/*.html'], exclude: [] } : def.routes;
    const routeFiles = [];
    if (Array.isArray(wanted)) {
        for (const route of wanted) {
            const file = existingFile(outDir, routeToFile(route).replace(/\/index\.html$/, '')) ?? routeToFile(route);
            if (!fs.existsSync(path.join(outDir, file))) fail(`${def.slug}: route ${route} → ${file} not in the build output`);
            routeFiles.push(file);
        }
    } else {
        for (const f of allHtml) {
            if (matchesAny(f, wanted.include ?? ['**/*.html']) && !matchesAny(f, wanted.exclude ?? [])) routeFiles.push(f);
        }
    }
    if (routeFiles.length === 0) fail(`${def.slug}: no routes matched`);

    const assets = new Map(); // snapshot path → {sha256, bytes, kind, refs:Set}
    const aliases = new Map(); // dist path that was not copied → snapshot path that stands in for it
    const skipped = [];
    const external = new Map();
    const scriptsByRoute = {};
    const routes = [];

    const addAsset = (rel, refBy, source = outDir, prefix = 'assets') => {
        const full = path.join(source, rel);
        if (!fs.existsSync(full) || !fs.statSync(full).isFile()) {
            skipped.push({ path: rel, reason: 'missing in build output', referencedBy: refBy });
            return null;
        }
        const target = `${prefix}/${rel}`;
        if (!assets.has(target)) {
            const bytes = fs.readFileSync(full);
            copyFile(full, path.join(snapshot, target));
            assets.set(target, { sha256: sha256(bytes), bytes: bytes.length, kind: kindOf(rel), referencedBy: new Set() });
        }
        assets.get(target).referencedBy.add(refBy);
        return target;
    };

    const scannedCss = new Set();
    const scanCssFile = (rel, refBy) => {
        const target = addAsset(rel, refBy);
        if (!target || scannedCss.has(rel)) return;
        scannedCss.add(rel);
        const css = fs.readFileSync(path.join(outDir, rel), 'utf8');
        for (const url of cssUrls(css)) {
            const r = resolveRef(url, '/' + path.posix.dirname(rel) + '/', siteOrigins, base);
            handleRef({ url, role: 'css-url', tag: 'css' }, r, '/' + rel);
        }
    };

    const handleRef = (ref, r, refBy) => {
        if (r.type === 'external') {
            const e = external.get(r.url) ?? { url: r.url, roles: new Set(), referencedBy: new Set() };
            e.roles.add(ref.role);
            e.referencedBy.add(refBy);
            external.set(r.url, e);
            return;
        }
        if (r.type !== 'local') return;
        const rel = existingFile(outDir, r.path) ?? r.path;
        const kind = kindOf(rel);
        if (ref.role === 'srcset-smaller') {
            const best = ref.aliasOf ? resolveRef(ref.aliasOf, refBy, siteOrigins, base) : null;
            if (best?.type === 'local') aliases.set(rel, `assets/${existingFile(outDir, best.path) ?? best.path}`);
            else skipped.push({ path: rel, reason: 'smaller srcset candidate', referencedBy: refBy });
            return;
        }
        if (ref.role === 'meta-preview') {
            skipped.push({ path: rel, reason: 'social preview image (og/twitter), never shipped', referencedBy: refBy });
            return;
        }
        if (kind === 'css') return scanCssFile(rel, refBy);
        if (kind === 'image' || kind === 'font') return void addAsset(rel, refBy);
        if (kind === 'script') return; // recorded in scripts.json
        skipped.push({ path: rel, reason: `not harvested (${kind}, role ${ref.role})`, referencedBy: refBy });
    };

    for (const file of routeFiles) {
        const route = fileToRoute(file);
        const html = fs.readFileSync(path.join(outDir, file), 'utf8');
        copyFile(path.join(outDir, file), path.join(snapshot, 'pages', file));
        const scan = scanHtml(html);
        for (const ref of scan.refs) handleRef(ref, resolveRef(ref.url, route, siteOrigins, base), route);
        scriptsByRoute[route] = scan.scripts.map((s) => {
            if (!s.src) return s;
            const r = resolveRef(s.src, route, siteOrigins, base);
            if (r.type === 'local') {
                const full = path.join(outDir, r.path);
                const bytes = fs.existsSync(full) ? fs.statSync(full).size : null;
                return { ...s, src: '/' + r.path, bytes, notCopied: true };
            }
            return { ...s, external: true };
        });
        const buf = Buffer.from(html);
        routes.push({ route, file: `pages/${file}`, title: scan.title, bytes: buf.length, sha256: sha256(buf) });
    }

    // Astro emits one derivative per transform (`name.SRCHASH_TRANSFORM.ext`). Derivatives of
    // the same source are the same picture: keep the largest file, alias the others to it.
    const groups = new Map();
    for (const [target, a] of assets) {
        if (a.kind !== 'image') continue;
        const m = target.match(/^(assets\/(?:.*\/)?_astro\/)(.+)\.([A-Za-z0-9_-]{8})_[A-Za-z0-9_-]+\.[a-z0-9]+$/i);
        if (!m) continue;
        const key = `${m[1]}${m[2]}.${m[3]}`;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(target);
    }
    for (const members of groups.values()) {
        if (members.length < 2) continue;
        members.sort((x, y) => assets.get(y).bytes - assets.get(x).bytes || x.localeCompare(y));
        const [keep, ...drop] = members;
        for (const d of drop) {
            for (const r of assets.get(d).referencedBy) assets.get(keep).referencedBy.add(r);
            assets.delete(d);
            fs.rmSync(path.join(snapshot, d));
            aliases.set(d.slice('assets/'.length), keep);
        }
    }
    for (const [from, to] of aliases) {
        if (!assets.has(to)) aliases.delete(from);
    }

    // Unreferenced bundles: names only (contract: JS is never copied).
    const bundles = listFiles(outDir)
        .filter((f) => kindOf(f) === 'script')
        .map((f) => ({ path: f, bytes: fs.statSync(path.join(outDir, f)).size }));

    // 2. Content files (copy text sources verbatim; they are reference data only).
    const contentFiles = [];
    if (def.content.length > 0) {
        for (const f of listFiles(src)) {
            if (!matchesAny(f, def.content)) continue;
            if (matchesAny(f, def.exclude)) continue;
            const ext = extOf(f);
            if (!CONTENT_EXT.has(ext) && !IMAGE_EXT.has(ext)) continue;
            copyFile(path.join(src, f), path.join(snapshot, 'content', f));
            contentFiles.push(f);
        }
    }

    // 3. Extras (release zips): only the listed globs.
    const extraFiles = [];
    for (const extra of extras) {
        const take = extra.take ?? ['**'];
        for (const f of extra.files) {
            if (!matchesAny(f, take)) continue;
            if (matchesAny(f, extra.skip ?? [])) continue;
            const target = `extras/${extra.name}/${f}`;
            const bytes = fs.readFileSync(path.join(extra.unpacked, f));
            copyFile(path.join(extra.unpacked, f), path.join(snapshot, target));
            assets.set(target, { sha256: sha256(bytes), bytes: bytes.length, kind: kindOf(f), referencedBy: new Set([`extra:${extra.name}`]) });
            extraFiles.push(target);
        }
    }

    // 4. Extra licence files.
    const licenceCopies = [];
    for (const lf of def.licenceFiles) {
        const full = path.join(src, lf);
        if (!fs.existsSync(full)) fail(`${def.slug}: licence file ${lf} not found`);
        // Never a node_modules dir in the snapshot (Mutagen and most tools skip those).
        const target = lf.replace(/(^|\/)node_modules\//g, '$1npm/');
        copyFile(full, path.join(snapshot, 'licences', target));
        licenceCopies.push(`licences/${target}`);
    }

    // 5. Manifests.
    const assetJson = {};
    for (const [p, a] of [...assets.entries()].sort(([x], [y]) => x.localeCompare(y))) {
        assetJson[p] = { bytes: a.bytes, kind: a.kind, referencedBy: [...a.referencedBy].sort(), sha256: a.sha256 };
    }
    const dedupSkipped = [];
    const seen = new Set();
    for (const s of skipped.sort((x, y) => (x.path + x.reason).localeCompare(y.path + y.reason))) {
        const key = s.path + '|' + s.reason;
        if (seen.has(key)) continue;
        seen.add(key);
        dedupSkipped.push(s);
    }
    writeJson(path.join(snapshot, 'routes.json'), { routes: routes.sort((a, b) => a.route.localeCompare(b.route)) });
    writeJson(path.join(snapshot, 'assets.json'), {
        aliases: Object.fromEntries([...aliases.entries()].sort(([x], [y]) => x.localeCompare(y))),
        external: [...external.values()]
            .map((e) => ({ url: e.url, roles: [...e.roles].sort(), referencedBy: [...e.referencedBy].sort() }))
            .sort((a, b) => a.url.localeCompare(b.url)),
        files: assetJson,
        skipped: dedupSkipped,
    });
    writeJson(path.join(snapshot, 'scripts.json'), {
        bundles,
        note: 'JavaScript is never copied into the snapshot (contract §6/§10). Names are kept for reference only.',
        routes: scriptsByRoute,
    });
    if (contentFiles.length) writeJson(path.join(snapshot, 'content.json'), { files: contentFiles.map((f) => `content/${f}`) });

    const files = listFiles(snapshot);
    const bytes = files.reduce((n, f) => n + fs.statSync(path.join(snapshot, f)).size, 0);
    return { routes, files: files.length, bytes, external: external.size, skipped: dedupSkipped.length, contentFiles, extraFiles, licenceCopies };
}

// ---------------------------------------------------------------- licence

function readLicence(src, def) {
    const name = def.licenceFile ?? 'LICENSE';
    const file = path.join(src, name);
    if (!fs.existsSync(file)) fail(`${def.slug}: ${name} not found in upstream`);
    const text = fs.readFileSync(file, 'utf8');
    const copyright = text.split('\n').map((l) => l.trim()).find((l) => /^copyright\b/i.test(l)) ?? null;
    let spdx = null;
    if (/^\s*MIT License/m.test(text) && /Permission is hereby granted, free of charge/.test(text)) spdx = 'MIT';
    if (spdx !== def.licence) fail(`${def.slug}: LICENSE reads as ${spdx ?? 'unknown'}, upstream.json expects ${def.licence}`);
    return { text, copyright, spdx, file: name };
}

// ---------------------------------------------------------------- main per template

async function harvest(slug, opts) {
    const started = Date.now();
    const def = loadUpstream(slug);
    const templateDir = path.join(TEMPLATES_DIR, slug);
    const lockFile = path.join(templateDir, 'upstream.lock.json');
    const previous = fs.existsSync(lockFile) ? readJson(lockFile) : null;
    let harvestedAt = opts.date;
    if (!harvestedAt) {
        if (previous && previous.commit === def.commit && previous.harvestedAt) harvestedAt = previous.harvestedAt;
        else fail(`${slug}: pass --date=YYYY-MM-DD (first harvest or new commit)`);
    }

    log(`\n== ${slug} (${def.family}) ${def.repo} @ ${def.ref}`);
    const cacheDir = path.join(CACHE_ROOT, slug);
    const { src, commit, commitDate } = checkout(def, cacheDir, opts);
    const extras = await fetchExtras(def, cacheDir, opts);

    let tools = { node: null, npm: null, image: null, imageDigest: null };
    if (def.build) {
        if (opts.build) {
            const b = dockerBuild(def, src);
            tools = { node: b.nodeVersion, npm: b.npmVersion, image: b.image, imageDigest: b.digest };
            debug(b.log);
        } else if (previous?.tools) {
            tools = { node: previous.tools.node, npm: previous.tools.npm, image: previous.tools.image, imageDigest: previous.tools.imageDigest };
        }
        for (const pkg of ['astro', 'tailwindcss', '@tailwindcss/vite', 'sharp', 'vite']) {
            tools[pkg] = packageVersion(src, pkg);
        }
        const dirty = run('git', ['-C', src, 'status', '--porcelain', '--untracked-files=no']).stdout.trim();
        if (dirty) log(`  note: the build modified tracked files:\n${dirty}`);
    }

    const licence = readLicence(src, def);
    const result = collect(def, { src, extras });
    fs.writeFileSync(path.join(templateDir, 'LICENSE.upstream'), licence.text);

    const lock = {
        build: def.build ? { command: def.build.command, install: def.build.install, network: !!def.build.network } : null,
        commit,
        commitDate,
        copyright: licence.copyright,
        extras: extras.map((e) => ({ name: e.name, sha256: e.sha256, url: e.url })),
        family: def.family,
        harvestedAt,
        harvester: HARVESTER_VERSION,
        licence: licence.spdx,
        licenceFile: licence.file,
        ref: def.ref,
        repo: def.repo,
        routes: result.routes.map((r) => r.route),
        slug,
        snapshot: { bytes: result.bytes, files: result.files },
        theme: def.theme,
        tools,
    };
    writeJson(lockFile, lock);
    const secs = ((Date.now() - started) / 1000).toFixed(1);
    log(`  commit ${commit.slice(0, 7)} (${commitDate.slice(0, 10)}), ${result.routes.length} route(s), ${result.files} files, ${(result.bytes / 1024).toFixed(0)} KB, ${result.external} external ref(s), ${result.skipped} skipped, ${secs}s`);
    return { slug, ok: true, commit, routes: result.routes.length, files: result.files, bytes: result.bytes };
}

async function main() {
    const opts = parseArgs(process.argv.slice(2));
    if (opts.help || (!opts.all && opts.slugs.length === 0)) {
        usage();
        process.exit(opts.help ? 0 : 2);
    }
    VERBOSE = opts.verbose;
    const slugs = opts.all
        ? fs.readdirSync(TEMPLATES_DIR).filter((d) => fs.existsSync(path.join(TEMPLATES_DIR, d, 'upstream.json'))).sort()
        : opts.slugs;
    const results = [];
    for (const slug of slugs) {
        try {
            results.push(await harvest(slug, opts));
        } catch (error) {
            if (!(error instanceof HarvestError)) throw error;
            console.error(`\n!! ${slug}: ${error.message}`);
            results.push({ slug, ok: false, error: error.message.split('\n')[0] });
        }
    }
    if (results.length > 1) {
        log('\nSummary');
        for (const r of results) {
            log(r.ok ? `  ok    ${r.slug.padEnd(14)} ${r.commit.slice(0, 7)} ${String(r.routes).padStart(3)} routes ${String(r.files).padStart(4)} files ${(r.bytes / 1024).toFixed(0).padStart(6)} KB` : `  FAIL  ${r.slug.padEnd(14)} ${r.error}`);
        }
    }
    process.exit(results.every((r) => r.ok) ? 0 : 1);
}

main().catch((error) => {
    console.error(error instanceof HarvestError ? error.message : error);
    process.exit(1);
});
