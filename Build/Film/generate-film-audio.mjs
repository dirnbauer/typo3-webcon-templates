#!/usr/bin/env node
/**
 * Generates the templates film's narration through fal.ai: one line per beat
 * (ElevenLabs text to speech, with word timestamps). The music is not made
 * here: Build/Film/music/synthesiser.mjs synthesises it from the repository
 * alone, and render-film.mjs mixes it. The voice files and
 * narration.json — the lines, where they start, how long they really are and
 * when each word is spoken — land in Build/Film/audio/. film.html reads
 * narration.json for the captions and the montage cuts, render-film.mjs for
 * the mix and the WebVTT captions.
 *
 *   FAL_KEY=… node Build/Film/generate-film-audio.mjs --voice            # all narration lines
 *   FAL_KEY=… node Build/Film/generate-film-audio.mjs --voice --line=7   # one line again
 *   node Build/Film/generate-film-audio.mjs --retime                     # new `at` values, same audio
 *
 * Every line is transcribed back (Whisper) and the transcript is stored as
 * `heard`, so a misread word ("T Y P O") shows up without listening.
 *
 * The voice is one of ElevenLabs' own library voices; it does not imitate a
 * real person.
 */

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const AUDIO = join(ROOT, 'Build/Film/audio');
const KEY = process.env.FAL_KEY;

const VOICE = 'George';
/**
 * One line per beat of film.html. `at` is where the line starts (ms); `say`
 * is what the voice reads, `show` what the caption prints (digits and
 * product names where the voice spells them out). A line has to end before
 * the next one starts: the script warns when one runs over. George at 0.9
 * speaks about 2.1 words a second; time the scenes to the measured lengths.
 */
const LINES = [
    // Opener: the problem.
    { at: 700, say: 'Modern site templates look wonderful.', show: 'Modern site templates look wonderful.' },
    { at: 3900, say: 'The CMS sites built from them rarely do.', show: 'The CMS sites built from them rarely do.' },
    // Title.
    { at: 8700, say: 'So we rebuilt ten of them, for typo three.', show: 'So we rebuilt ten of them, for TYPO3.' },
    // Montage: the ten, named as they appear.
    { at: 13400, say: 'A dental studio. A tasting counter. An architect. A therapy practice. A furniture workshop.', show: 'A dental studio. A tasting counter. An architect. A therapy practice. A furniture workshop.' },
    { at: 21100, say: "An AI product. A potter's studio. A news magazine. A journal. And a yoga studio.", show: "An AI product. A potter's studio. A news magazine. A journal. And a yoga studio." },
    // Signature moments.
    { at: 30700, say: 'Each one keeps what made its original special.', show: 'Each one keeps what made its original special.' },
    { at: 39200, say: 'Two hundred and thirty-seven pages in all, ready to edit.', show: '237 pages in all, ready to edit.' },
    // Edit it on the page.
    { at: 45100, say: 'And all of it is typo three. Click a headline, and type.', show: 'And all of it is TYPO3. Click a headline, and type.' },
    { at: 50600, say: 'Open the element library: the site\'s own elements, with previews.', show: 'Open the element library: the site\'s own elements, with previews.' },
    { at: 56700, say: 'Drag one in, and it arrives in the site\'s own style.', show: 'Drag one in, and it arrives in the site\'s own style.' },
    // How it works.
    { at: 62700, say: 'One extension, with a site set per template.', show: 'One extension, with a site set per template.' },
    { at: 66800, say: 'Eighteen shared element types, re-skinned for every site, in Fluid five point three components.', show: '18 shared element types, re-skinned for every site, in Fluid 5.3 components.' },
    { at: 73900, say: 'A mini importer reads each MIT-licensed original. A seeder builds the site.', show: 'A mini importer reads each MIT-licensed original. A seeder builds the site.' },
    // Recap and call to action.
    { at: 81000, say: 'Ten templates. One extension. Explore all ten, live, in the lab.', show: 'Ten templates. One extension. Explore all ten, live, in the lab.' },
];
/** The voice: unhurried, soft and close, a designer talking about work he cares about. */
const DELIVERY = { stability: 0.62, similarity_boost: 0.78, style: 0.18, speed: 0.9 };

/** The film's length (ms), from film.html: a line must end 2.5 s before it. */
const FILM_MS = 89000;

const argument = (name) => process.argv.find((arg) => arg.startsWith(`--${name}=`))?.split('=')[1];
const has = (name) => process.argv.includes(`--${name}`);

function requireKey() {
    if (!KEY) {
        console.error('FAL_KEY is not set.');
        process.exit(1);
    }
}

async function fal(endpoint, input) {
    const response = await fetch(`https://fal.run/${endpoint}`, {
        method: 'POST',
        headers: { Authorization: `Key ${KEY}`, 'Content-Type': 'application/json' },
        body: JSON.stringify(input),
    });
    if (!response.ok) {
        throw new Error(`${endpoint}: ${response.status} ${(await response.text()).slice(0, 300)}`);
    }
    return response.json();
}

async function download(url, file) {
    const response = await fetch(url);
    if (!response.ok) throw new Error(`download ${url}: ${response.status}`);
    writeFileSync(file, Buffer.from(await response.arrayBuffer()));
}

const seconds = (file) => Number(execFileSync('ffprobe', ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', file]).toString().trim());

/**
 * ElevenLabs' character alignment (one or more chunks of characters with start
 * and end times in seconds) → [{word, start, end}] in ms from the line's start.
 */
function words(timestamps) {
    const out = [];
    for (const chunk of Array.isArray(timestamps) ? timestamps : [timestamps].filter(Boolean)) {
        const characters = chunk.characters ?? [];
        let current = null;
        characters.forEach((character, i) => {
            const start = Math.round((chunk.character_start_times_seconds?.[i] ?? 0) * 1000);
            const end = Math.round((chunk.character_end_times_seconds?.[i] ?? 0) * 1000);
            if (/\s/.test(character)) {
                if (current) out.push(current);
                current = null;
                return;
            }
            if (!current) current = { word: '', start, end };
            current.word += character;
            current.end = end;
        });
        if (current) out.push(current);
    }
    return out;
}

function readNarration() {
    return JSON.parse(readFileSync(join(AUDIO, 'narration.json'), 'utf8'));
}

function writeNarration(narration) {
    writeFileSync(join(AUDIO, 'narration.json'), JSON.stringify(narration, null, 2) + '\n');
    for (const [index, line] of narration.lines.entries()) {
        const next = narration.lines[index + 1];
        if (next && line.at + line.duration > next.at - 150) {
            console.warn(`line ${index + 1} runs to ${line.at + line.duration} ms, into line ${index + 2} at ${next.at} ms`);
        }
        const end = line.at + line.duration;
        if (end > FILM_MS - 2500) console.warn(`line ${index + 1} ends at ${end} ms, too close to the end`);
    }
}

mkdirSync(AUDIO, { recursive: true });

if (has('voice')) {
    requireKey();
    const onlyLine = argument('line') ? Number(argument('line')) : null;
    const before = onlyLine ? readNarration() : {};
    const previous = before.lines ?? [];
    const lines = [];
    for (const [index, line] of LINES.entries()) {
        if (onlyLine && index + 1 !== onlyLine) {
            const kept = previous[index];
            lines.push({ ...line, file: kept.file, duration: kept.duration, words: kept.words, heard: kept.heard });
            continue;
        }
        const result = await fal('fal-ai/elevenlabs/tts/multilingual-v2', {
            text: line.say,
            voice: VOICE,
            ...DELIVERY,
            speed: line.speed ?? DELIVERY.speed,
            language_code: 'en',
            timestamps: true,
            previous_text: LINES[index - 1]?.say ?? null,
            next_text: LINES[index + 1]?.say ?? null,
        });
        const file = `voice-${String(index + 1).padStart(2, '0')}.mp3`;
        await download(result.audio.url, join(AUDIO, file));
        const duration = Math.round(seconds(join(AUDIO, file)) * 1000);
        let heard = '';
        try {
            heard = (await fal('fal-ai/whisper', { audio_url: result.audio.url, task: 'transcribe', language: 'en', chunk_level: 'none' })).text?.trim() ?? '';
        } catch (error) {
            heard = `(no transcript: ${error.message.slice(0, 80)})`;
        }
        lines.push({ ...line, file, duration, words: words(result.timestamps), heard });
        console.log(`${file}  ${duration} ms  ${line.say}\n            heard: ${heard}`);
    }
    // One line again keeps where the music enters.
    writeNarration({ voice: VOICE, delivery: DELIVERY, musicAt: before.musicAt ?? 0, lines });
}

if (has('retime')) {
    // New start times from LINES, the same audio.
    const narration = readNarration();
    narration.lines = narration.lines.map((line, index) => ({ ...line, at: LINES[index].at, show: LINES[index].show }));
    writeNarration(narration);
    for (const line of narration.lines) console.log(`${String(line.at).padStart(6)} → ${String(line.at + line.duration).padStart(6)}  ${line.show}`);
}
