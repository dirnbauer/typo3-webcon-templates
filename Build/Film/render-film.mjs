#!/usr/bin/env node
/**
 * Renders the templates film (Build/Film/film.html) to video.
 *
 *   node Build/Film/render-film.mjs                        # MP4, WebP poster, WebVTT, film.json
 *   node Build/Film/render-film.mjs --stills=1500,29600    # PNG stills into ~/.cache/webcon-templates/film/stills, for checking
 *   node Build/Film/render-film.mjs --remix                # new soundtrack on the current picture
 *   node Build/Film/render-film.mjs --reencode             # web encode + soundtrack from the last master
 *   node Build/Film/render-film.mjs --workers=3            # frames rendered by three pages in parallel
 *
 * Every motion in the film is a paused Web Animation or a function of the
 * time, and the footage is numbered frames, so each frame is rendered by
 * seeking the timeline, never by waiting: the output is the same on every
 * machine and every run. Frames go straight into ffmpeg through a pipe.
 *
 * The deliverables land in Resources/Private/Fixtures/Overview/film/ with the
 * film's content hash in their names (the overview page's seeder imports by
 * file name and never re-imports a name it already has), next to film.json,
 * which names them for the overview page.
 *
 * Needs ffmpeg with libx264, cwebp, the footage from capture-film-footage.mjs
 * (in the film cache, served to film.html at /cache/)
 * and, for the soundtrack, Build/Film/audio/ from generate-film-audio.mjs: each
 * narration line at its time, the music (the film's own, synthesised by
 * Build/Film/music/synthesiser.mjs to the length it plays, from narration.json
 * `musicAt` to the end of the scenes) 15 LU below the voice and 10 % louder
 * in the pauses, faded in and out, then one measured gain to -16 LUFS and a
 * peak limiter. The captions (burned in, and the WebVTT file) come from the
 * same narration.json.
 *
 * The film opens on a start card and ends on its closing card held still
 * (film.html, window.CLOCK): narration.json keeps scene times; the soundtrack
 * and the WebVTT cues follow the scenes, LEAD ms into the film, and the
 * soundtrack is silent under the start card and after the last scene.
 */

import { spawn, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, createReadStream, existsSync, mkdirSync, readFileSync, readdirSync, renameSync, statSync, unlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { homedir } from 'node:os';
import { dirname, extname, join, normalize, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { bedFile } from './music/synthesiser.mjs';

/** The music bed (Build/Film/music/synthesiser.mjs): light, design-led. */
const BED = 'bright';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const LAB = resolve(ROOT, '../..');
/**
 * Frames, renders and stills live outside the lab tree (Mutagen would copy
 * them into the container): ~/.cache/webcon-templates/film, or FILM_CACHE.
 */
const CACHE = process.env.FILM_CACHE ?? join(homedir(), '.cache/webcon-templates/film');
const OUT = join(CACHE, 'out');
const STILLS = join(CACHE, 'stills');
const TARGET = join(ROOT, 'Resources/Private/Fixtures/Overview/film');
const AUDIO = join(ROOT, 'Build/Film/audio');
/** How far the music sits below the voice while it speaks, in LU. */
const MUSIC_DB = 15;
/** How much louder the music gets in the pauses: 10 %. */
const BREAK_LIFT = 1.1;
const FPS = 30;
const SIZE = { width: 1920, height: 1080 };
/**
 * x264 quality of the web encode (preset veryslow). The film autoplays on the
 * overview page; at 1080p with 26 s of real scroll footage, 29 keeps text and
 * photographs clean at about 1 Mbit/s (25 doubled the file, 28 at preset
 * slow was a third larger for no visible gain).
 */
const CRF = 29;
const NAME = 'templates-film';
const ALT = 'Product film, {duration} seconds: ten modern site templates rebuilt as complete TYPO3 v14 sites. '
    + 'A montage shows the ten home pages: Odera, Ombra, Quell, Fernlow, Atelier Kō, Parley, Ocra, Halftone, Quiet Pages and Yoga Fitness. '
    + 'Then come details of five of them, a wall of all 237 pages and inline editing in the TYPO3 Visual Editor. '
    + 'Last, how it works: a site set per template, 18 shared element types in Fluid 5.3 components, a mini importer and a seeder. '
    + 'Narrated, with English captions.';

const { chromium } = createRequire(join(LAB, 'packages/desiderio/package.json'))('playwright');

const argument = (name) => process.argv.find((arg) => arg.startsWith(`--${name}=`))?.split('=')[1];
const stills = argument('stills')?.split(',').map(Number);
const remix = process.argv.includes('--remix');
const reencode = process.argv.includes('--reencode');
const workers = Number(argument('workers') ?? 3);
/** Test renders: --range=13000,19000 renders only that stretch into out/range.mp4; --query=grain=0 is passed to film.html. */
const range = argument('range')?.split(',').map(Number);
const query = argument('query') ? `?${argument('query')}` : '';

const TYPES = { '.html': 'text/html', '.json': 'application/json', '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.woff2': 'font/woff2', '.woff': 'font/woff', '.css': 'text/css', '.js': 'text/javascript', '.mp3': 'audio/mpeg' };
// The package at /, the film cache (footage) at /cache/.
const server = createServer((request, response) => {
    const path = normalize(decodeURIComponent(new URL(request.url, 'http://localhost').pathname));
    const [base, rest] = path.startsWith('/cache/') ? [CACHE, path.slice('/cache'.length)] : [ROOT, path];
    const file = join(base, rest);
    if (!file.startsWith(base) || !existsSync(file) || statSync(file).isDirectory()) {
        response.writeHead(404).end();
        return;
    }
    response.writeHead(200, { 'Content-Type': TYPES[extname(file)] ?? 'application/octet-stream', 'Cache-Control': 'max-age=3600' });
    createReadStream(file).pipe(response);
});
await new Promise((done) => server.listen(0, '127.0.0.1', done));
const base = `http://127.0.0.1:${server.address().port}`;

/** Integrated loudness of a file in LUFS (EBU R128). */
function lufs(file) {
    const report = spawnSync('ffmpeg', ['-hide_banner', '-nostats', '-i', file, '-af', 'ebur128=framelog=quiet', '-f', 'null', '-'], { encoding: 'utf8' }).stderr;
    const match = [...report.matchAll(/I:\s+(-?[0-9.]+) LUFS/g)].pop();
    if (!match) throw new Error(`No loudness for ${file}`);
    return Number(match[1]);
}

function ffmpeg(args, input) {
    return new Promise((done, fail) => {
        const process = spawn('ffmpeg', ['-hide_banner', '-loglevel', 'error', '-y', ...args], { stdio: [input ? 'pipe' : 'ignore', 'inherit', 'inherit'] });
        process.on('error', fail);
        process.on('close', (code) => (code === 0 ? done() : fail(new Error(`ffmpeg exited with ${code}`))));
        if (input) input(process.stdin);
    });
}

const vttTime = (ms) => {
    const h = Math.floor(ms / 3600000);
    const m = Math.floor((ms % 3600000) / 60000);
    const s = Math.floor((ms % 60000) / 1000);
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}.${String(ms % 1000).padStart(3, '0')}`;
};

/** WebVTT captions from the narration lines, timed like the burned-in ones. */
function captions(lines, duration) {
    const cues = lines.map((line, i) => {
        const start = Math.max(0, line.at - 60);
        const end = Math.min(duration, line.at + line.duration + 240);
        return `${i + 1}\n${vttTime(start)} --> ${vttTime(end)}\n${line.show}\n`;
    });
    return `WEBVTT - Ten templates for TYPO3 (narration, English)\n\n${cues.join('\n')}`;
}

/**
 * Scores the film (when Build/Film/audio/ is there), names it, its poster and
 * captions by the film's hash and writes film.json.
 */
async function finish(mp4, posterPng, duration, clock) {
    const narrationFile = join(AUDIO, 'narration.json');
    const scenes = existsSync(narrationFile) ? JSON.parse(readFileSync(narrationFile, 'utf8')) : { lines: [] };
    // Scene times to film times: the scenes start LEAD ms into the film and
    // the music fades out where they end.
    const narration = { ...scenes, lines: scenes.lines.map((line) => ({ ...line, at: line.at + clock.lead })), musicAt: (scenes.musicAt ?? 0) + clock.lead };
    const until = (clock.lead + clock.content) / 1000;
    const end = duration / 1000;
    if (narration.lines.length) {
        const { lines, musicAt = 0 } = narration;
        // The film's own bed, exactly as long as it plays: its last chord rings out where the scenes end.
        const music = bedFile(OUT, BED, until * 1000 - musicAt);
        // The music sits MUSIC_DB below the voice while it speaks and rises by
        // exactly BREAK_LIFT in the pauses: a volume automation, not a
        // compressor, so nothing pumps. Both levels follow from the measured
        // loudness of the stems, whatever the generator produced.
        const voiceLufs = lines.reduce((sum, line) => sum + lufs(join(AUDIO, line.file)), 0) / lines.length;
        const musicGain = 10 ** ((voiceLufs - MUSIC_DB - lufs(music)) / 20);
        const speaking = lines.map((line) => `between(t,${(line.at - 100) / 1000},${(line.at + line.duration + 150) / 1000})`).join('+');
        const musicVolume = `${(musicGain * BREAK_LIFT).toFixed(5)}-${(musicGain * (BREAK_LIFT - 1)).toFixed(5)}*(${speaking})`;
        const inputs = ['-i', music, ...lines.flatMap((line) => ['-i', join(AUDIO, line.file)])];
        const voices = lines.map((line, i) => `[${i + 1}:a]aformat=sample_rates=44100:channel_layouts=stereo,adelay=${line.at}|${line.at}[v${i}]`);
        const graph = [
            ...voices,
            `${lines.map((_, i) => `[v${i}]`).join('')}amix=inputs=${lines.length}:normalize=0[voice]`,
            `[0:a]aformat=sample_rates=44100:channel_layouts=stereo,adelay=${musicAt}|${musicAt},volume='${musicVolume}':eval=frame,afade=t=in:st=${musicAt / 1000}:d=1.2,afade=t=out:st=${until - 2.2}:d=2.2,apad=whole_dur=${end}[music]`,
            `[music][voice]amix=inputs=2:normalize=0,atrim=0:${end}[mix]`,
        ].join(';');
        // Mix, measure, then one static gain to -16 LUFS and a peak limiter.
        const raw = join(OUT, 'soundtrack-raw.wav');
        await ffmpeg([...inputs, '-filter_complex', graph, '-map', '[mix]', '-ar', '44100', raw]);
        const gain = (-16 - lufs(raw)).toFixed(2);
        const scored = join(OUT, 'film-scored.mp4');
        await ffmpeg(['-i', mp4, '-i', raw, '-map', '0:v', '-map', '1:a', '-c:v', 'copy', '-af', `volume=${gain}dB,alimiter=limit=0.84:level=false`, '-c:a', 'aac', '-b:a', '128k', '-ar', '44100', '-movflags', '+faststart', '-t', String(end), scored]);
        unlinkSync(raw);
        renameSync(scored, mp4);
        console.log(`soundtrack: ${lines.length} narration lines + music from ${musicAt} ms, ${MUSIC_DB} dB below the voice, +${Math.round((BREAK_LIFT - 1) * 100)}% in the pauses, ${gain} dB to -16 LUFS`);
    }

    mkdirSync(TARGET, { recursive: true });
    const hash = createHash('sha256').update(readFileSync(mp4)).digest('hex').slice(0, 8);
    for (const old of readdirSync(TARGET).filter((name) => name.startsWith(`${NAME}-`))) unlinkSync(join(TARGET, old));
    const names = { mp4: `${NAME}-${hash}.mp4`, poster: `${NAME}-poster-${hash}.webp`, vtt: `${NAME}-${hash}.en.vtt` };
    renameSync(mp4, join(TARGET, names.mp4));
    if (posterPng.endsWith('.webp')) renameSync(posterPng, join(TARGET, names.poster));
    else {
        const webp = spawnSync('cwebp', ['-quiet', '-q', '84', '-m', '6', posterPng, '-o', join(TARGET, names.poster)]);
        if (webp.status !== 0) throw new Error(`cwebp failed: ${webp.stderr}`);
    }
    writeFileSync(join(TARGET, names.vtt), captions(narration.lines, duration));
    const size = (name) => statSync(join(TARGET, name)).size;
    const manifest = {
        title: 'Ten templates for TYPO3',
        mp4: names.mp4,
        poster: names.poster,
        vtt: names.vtt,
        duration: Math.round(duration) / 1000,
        width: SIZE.width,
        height: SIZE.height,
        fps: FPS,
        alt: ALT.replace('{duration}', String(Math.round(duration / 1000))),
        captions: { language: 'en', label: 'English', burnedIn: true, note: 'The captions are also in the picture (the film autoplays muted); do not mark the track default.' },
        bytes: { mp4: size(names.mp4), poster: size(names.poster), vtt: size(names.vtt) },
        generator: 'Build/Film/render-film.mjs',
    };
    writeFileSync(join(TARGET, 'film.json'), JSON.stringify(manifest, null, 2) + '\n');
    for (const name of [...Object.values(names), 'film.json']) console.log(`${name}  ${(size(name) / 1024).toFixed(0)} KB`);
}

/** Opens the film in a page and waits until it is built. */
async function open(browser) {
    const page = await browser.newPage({ viewport: SIZE, deviceScaleFactor: 1 });
    page.on('pageerror', (error) => console.error(`film.html: ${error.message}`));
    await page.goto(`${base}/Build/Film/film.html${query}`, { waitUntil: 'load' });
    const duration = await page.evaluate(() => window.ready);
    const clock = await page.evaluate(() => window.CLOCK ?? null) ?? { lead: 0, content: duration };
    return { page, duration, clock };
}

mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();
const { page, duration, clock } = await open(browser);

if (remix) {
    // The picture of the current film, with a new soundtrack.
    const current = existsSync(TARGET) ? readdirSync(TARGET).find((name) => new RegExp(`^${NAME}-[0-9a-f]{8}\\.mp4$`).test(name)) : null;
    if (!current) throw new Error('No rendered film to remix.');
    await ffmpeg(['-i', join(TARGET, current), '-map', '0:v', '-c:v', 'copy', '-an', join(OUT, 'film.mp4')]);
    // The picture does not change, so the poster is kept (no footage needed).
    const poster = join(OUT, 'poster.webp');
    copyFileSync(join(TARGET, current.replace(`${NAME}-`, `${NAME}-poster-`).replace('.mp4', '.webp')), poster);
    await finish(join(OUT, 'film.mp4'), poster, duration, clock);
} else if (range) {
    const [from, to] = range;
    const file = join(OUT, `range${query.replace(/[^a-z0-9]+/gi, '-')}.mp4`);
    await ffmpeg(['-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'png', '-i', '-', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '8', '-pix_fmt', 'yuv420p', file], async (stdin) => {
        for (let t = from; t < to; t += 1000 / FPS) {
            await page.evaluate((time) => window.seek(time), t);
            const png = await page.screenshot({ type: 'png' });
            if (!stdin.write(png)) await new Promise((done) => stdin.once('drain', done));
        }
        stdin.end();
    });
    console.log(file);
} else if (stills) {
    mkdirSync(STILLS, { recursive: true });
    for (const t of stills) {
        await page.evaluate((time) => window.seek(time), t);
        await page.screenshot({ path: join(STILLS, `still-${t}.png`) });
        console.log(join(STILLS, `still-${t}.png`));
    }
} else {
    const master = join(OUT, 'master.mp4');
    const frames = Math.round((duration / 1000) * FPS);
    if (reencode && !existsSync(master)) throw new Error('No master to re-encode: render the film first.');
    if (!reencode) {
        // A near-lossless master, rendered in parallel parts and joined.
        const parts = Math.max(1, workers);
        const per = Math.ceil(frames / parts);
        const started = Date.now();
        const pages = [page, ...(await Promise.all(Array.from({ length: parts - 1 }, () => open(browser).then((o) => o.page))))];
        await Promise.all(pages.map((worker, k) => {
            const first = k * per;
            const last = Math.min(frames, first + per);
            return ffmpeg(['-f', 'image2pipe', '-framerate', String(FPS), '-c:v', 'png', '-i', '-', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '8', '-pix_fmt', 'yuv420p', join(OUT, `part-${k}.mp4`)], async (stdin) => {
                for (let frame = first; frame < last; frame++) {
                    await worker.evaluate((time) => window.seek(time), (frame * 1000) / FPS);
                    const png = await worker.screenshot({ type: 'png' });
                    if (!stdin.write(png)) await new Promise((done) => stdin.once('drain', done));
                    if ((frame - first) % 90 === 0) console.log(`part ${k}: frame ${frame - first} / ${last - first}  (${Math.round((Date.now() - started) / 1000)} s)`);
                }
                stdin.end();
            });
        }));
        const list = join(OUT, 'parts.txt');
        writeFileSync(list, pages.map((_, k) => `file 'part-${k}.mp4'\n`).join(''));
        await ffmpeg(['-f', 'concat', '-safe', '0', '-i', list, '-c', 'copy', master]);
        pages.forEach((_, k) => unlinkSync(join(OUT, `part-${k}.mp4`)));
        unlinkSync(list);
        console.log(`master: ${frames} frames in ${Math.round((Date.now() - started) / 1000)} s`);
    }

    const mp4 = join(OUT, 'film.mp4');
    const poster = join(OUT, 'poster.png');
    // Web encode: H.264 High 4.1, 4:2:0, faststart so the page can start
    // playing before the file is in.
    await ffmpeg(['-i', master, '-c:v', 'libx264', '-preset', 'veryslow', '-crf', String(CRF), '-profile:v', 'high', '-level', '4.1', '-refs', '4', '-bf', '5', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-an', mp4]);
    // The poster is the frame film.html names as its most telling one.
    await page.evaluate((time) => window.seek(time), await page.evaluate(() => window.POSTER_AT ?? 0));
    await page.screenshot({ path: poster, type: 'png' });
    await finish(mp4, poster, duration, clock);
}

await browser.close();
server.close();
