// Puts a soundtrack under the two videos that have one: the intro (jingles over
// a quiet music bed) and the plugin demo (game sound and jingles, no music).
//   node tools/videos/sound.mjs intro  <video.mp4> <video.webm>
//   SOUND_FROM=<file with the foreground> node tools/videos/sound.mjs plugin <video.mp4> <video.webm>
// Writes public/videos/<name>-<hash>.{mp4,webm}. Only the video stream of the
// inputs is used, and it is copied as is.
import { execFileSync, spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { copyFileSync, existsSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const REPO = path.resolve(HERE, '../..');
const FF = process.env.FFMPEG ?? 'ffmpeg';
// Quieter than the -14 of streaming sites: this plays inside a page.
const LUFS = -19;

// "The Old Tower Inn" by RandomMind, CC0 (see README, Sound).
const MUSIC = path.join(HERE, 'Loop_The_Old_Tower_Inn.wav');
const MUSIC_URL = 'https://opengameart.org/sites/default/files/Loop_The_Old_Tower_Inn.wav';
// Per clip: how far the music sits below the loudest moment of the foreground
// (a jingle), or null for no music.
const MUSIC_BELOW = { intro: 16, plugin: null };
const DUCK = { ratio: 2, attack: 30, release: 600, below: 8 };
const FADE_IN = 1.5;
const FADE_OUT = 3;

// The finish jingles the site plays, at seconds into the intro: the claim going
// in, the bingo line, and Bob taking first place in the race.
const INTRO = [
    ['finish-quest-f57e76cc.m4a', 23.6, -6],
    ['finish-triumph-e2ebbc89.m4a', 29.2, 0],
    ['finish-medal-a0467a91.m4a', 43.3, 0],
];

const ff = (args) => execFileSync(FF, ['-hide_banner', '-y', '-loglevel', 'error', ...args], { encoding: 'utf8' });
const duration = (file) => Number(execFileSync(FF.replace(/ffmpeg(\.exe)?$/, 'ffprobe$1'),
    ['-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', file], { encoding: 'utf8' }));

// ebur128 reports on stderr, which execFileSync only hands back on failure.
function loudness(file) {
    const r = spawnSync(FF, ['-hide_banner', '-nostats', '-i', file, '-af', 'ebur128=framelog=info', '-f', 'null', '-'], { encoding: 'utf8' });
    const [frames, summary] = r.stderr.split('Summary:');
    const shortTerm = [...frames.matchAll(/S:\s*(-?[\d.]+)/g)].map((m) => Number(m[1]));
    return { integrated: Number(/I:\s+(-?[\d.]+) LUFS/.exec(summary)[1]), maxShortTerm: Math.max(...shortTerm) };
}

function introForeground(seconds, out) {
    const inputs = INTRO.flatMap(([file]) => ['-i', path.join(REPO, 'public/sounds', file)]);
    const parts = INTRO.map(([, at, gain], i) => `[${i}:a]volume=${gain}dB,adelay=${Math.round(at * 1000)}:all=1[j${i}]`);
    const mix = `${INTRO.map((_, i) => `[j${i}]`).join('')}amix=inputs=${INTRO.length}:normalize=0,apad=whole_dur=${seconds},atrim=end=${seconds}`;
    ff([...inputs, '-filter_complex', [...parts, mix].join(';'), '-ar', '48000', '-ac', '2', out]);
}

function withMusic(foreground, seconds, below, out) {
    const fg = loudness(foreground);
    const bed = loudness(MUSIC);
    const musicGain = fg.maxShortTerm - below - bed.integrated;
    const threshold = 10 ** ((fg.maxShortTerm - DUCK.below) / 20);
    const graph = [
        `[0:a]aresample=48000,aformat=channel_layouts=stereo,atrim=end=${seconds},asplit[fg][key]`,
        `[1:a]aresample=48000,aformat=channel_layouts=stereo,atrim=end=${seconds},volume=${musicGain.toFixed(2)}dB,`
            + `afade=t=in:d=${FADE_IN},afade=t=out:st=${(seconds - FADE_OUT).toFixed(2)}:d=${FADE_OUT}[bed]`,
        `[bed][key]sidechaincompress=threshold=${threshold.toFixed(5)}:ratio=${DUCK.ratio}:attack=${DUCK.attack}:release=${DUCK.release}[ducked]`,
        `[fg][ducked]amix=inputs=2:normalize=0:duration=first`,
    ].join(';');
    ff(['-i', foreground, '-stream_loop', '-1', '-i', MUSIC, '-filter_complex', graph, '-ar', '48000', '-ac', '2', out]);
    console.log(`music ${below} dB under the loudest jingle (${fg.maxShortTerm.toFixed(1)} LUFS short-term), `
        + `ducked above ${(fg.maxShortTerm - DUCK.below).toFixed(1)} at ${DUCK.ratio}:1`);
}

function mixTrack(foreground, seconds, below, out) {
    const raw = out.replace(/\.wav$/, '-raw.wav');
    if (below === null) {
        ff(['-i', foreground, '-vn', '-af', `atrim=end=${seconds}`, '-ar', '48000', '-ac', '2', raw]);
    } else {
        if (!existsSync(MUSIC)) throw new Error(`Download ${MUSIC_URL} to ${MUSIC}`);
        withMusic(foreground, seconds, below, raw);
    }
    // The limiter shaves the jingle peaks and with them some loudness, so the
    // gain is corrected until the limited result lands on the target.
    let gain = LUFS - loudness(raw).integrated;
    for (let pass = 0; pass < 4; pass++) {
        ff(['-i', raw, '-af', `volume=${gain.toFixed(2)}dB,alimiter=limit=0.84:level=false`, out]);
        const miss = LUFS - loudness(out).integrated;
        if (Math.abs(miss) < 0.2) break;
        gain += miss;
    }
    rmSync(raw);
}

function publish(name, file) {
    const hash = createHash('sha256').update(readFileSync(file)).digest('hex').slice(0, 8);
    const target = `${name}-${hash}${path.extname(file)}`;
    copyFileSync(file, path.join(REPO, 'public/videos', target));
    console.log(target, loudness(file).integrated.toFixed(1), 'LUFS');
}

const [clip, mp4, webm] = process.argv.slice(2);
const name = { intro: 'intro', plugin: 'plugin-demo' }[clip];
if (!name || !mp4 || !webm) throw new Error('Usage: sound.mjs intro|plugin <video.mp4> <video.webm>');

const tmp = path.join(tmpdir(), `sound-${Date.now()}`);
const seconds = duration(mp4);
let foreground;
if (clip === 'intro') {
    foreground = `${tmp}-fg.wav`;
    introForeground(seconds, foreground);
} else {
    // The 9:16 cut is rendered from the same timeline, so its soundtrack (game
    // audio plus the jingles) lines up with the 16:9 frame for frame.
    if (!process.env.SOUND_FROM) throw new Error('Set SOUND_FROM to a file with the plugin demo soundtrack (the 9:16 cut, plugin/reddit.jsonl).');
    foreground = process.env.SOUND_FROM;
}
const track = `${tmp}.wav`;
mixTrack(foreground, seconds, MUSIC_BELOW[clip], track);

ff(['-i', mp4, '-i', track, '-map', '0:v', '-map', '1:a', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '192k', '-shortest', '-movflags', '+faststart', `${tmp}.mp4`]);
ff(['-i', webm, '-i', track, '-map', '0:v', '-map', '1:a', '-c:v', 'copy', '-c:a', 'libopus', '-b:a', '160k', '-shortest', `${tmp}.webm`]);
publish(name, `${tmp}.mp4`);
publish(name, `${tmp}.webm`);
for (const f of [`${tmp}.mp4`, `${tmp}.webm`, track, `${tmp}-fg.wav`]) rmSync(f, { force: true });
