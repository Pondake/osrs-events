/**
 * The battleship pixel art, drawn in code on a grid of 16 pixels per square.
 * Every function paints on a 2D context; ships point right and are turned for
 * a standing one.
 */
export const CELL = 16;

const block = (g, color, x, y, w = 1, h = 1) => {
    g.fillStyle = color;
    g.fillRect(x, y, w, h);
};

function newCanvas(width, height) {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;

    return canvas;
}

function drawSail(g, x, y, height, flag) {
    block(g, '#00000055', x + 3, y + 1, 2, height);
    block(g, '#8d836d', x - 1, y, 5, height);
    block(g, '#efe6cd', x - 1, y, 4, height);
    block(g, '#fffaf0', x + 1, y + 1, 1, height - 2);
    block(g, flag, x, y + height / 2 - 1, 2, 2);
    block(g, '#3d2614', x - 2, y + height / 2, 1, 1);
}

export function drawFire(g, x = 0, y = 0, frame = 0) {
    block(g, '#1a0f0a', x + 3, y + 10, 10, 3);

    for (const [px, py, w, h, color] of [
        [5, 7, 6, 5, '#a31d0e'], [4, 5 + frame, 3, 6, '#d8371a'], [9, 4, 3, 7, '#d8371a'],
        [6, 3 + frame, 4, 8, '#ff7a1f'], [7, 6, 3, 5, '#ffc83d'], [8, 8, 1, 3, '#fff3c4'],
    ]) block(g, color, x + px, y + py, w, h);

    block(g, '#57534e', x + 6 + frame, y + 2 - frame, 2, 2);
    block(g, '#78716c', x + 9 - frame, y, 2, 1);
}

/** Frames 0 to 2 are a shot hitting the water, 3 is the ring that stays. */
export function drawSplash(g, frame = 3) {
    const light = '#d9f0f7';
    const dark = '#8cc3d6';
    const frames = [
        [[light, 7, 6, 2, 4]],
        [[light, 6, 2, 4, 9], [dark, 4, 6, 1, 4], [dark, 11, 5, 1, 5]],
        [[light, 7, 1, 1, 3], [light, 3, 4, 2, 2], [light, 11, 3, 2, 2], [dark, 4, 10, 8, 2]],
        [
            [dark, 5, 3, 6, 1], [dark, 3, 4, 2, 2], [dark, 11, 4, 2, 2], [dark, 2, 6, 1, 4], [dark, 13, 6, 1, 4],
            [dark, 3, 10, 2, 2], [dark, 11, 10, 2, 2], [dark, 5, 12, 6, 1], [light, 7, 7, 2, 2],
        ],
    ];

    for (const [color, x, y, w, h] of frames[frame]) block(g, color, x, y, w, h);
}

export function drawBoom(g, frame) {
    const radius = [2, 5, 7, 6][frame];

    for (let y = 0; y < CELL; y++) {
        for (let x = 0; x < CELL; x++) {
            const d = Math.hypot(x - 7.5, y - 7.5);
            if (d < radius) block(g, d < radius * 0.4 ? '#fff3c4' : d < radius * 0.7 ? '#ffb52e' : '#d8371a', x, y);
        }
    }

    if (frame === 3) block(g, '#3f3a36', 4, 4, 8, 8);
}

/** A cannonball still in the air, over its shadow on the water. */
export function drawBall(g) {
    for (const [color, x, y, w, h] of [
        ['#0f3546', 5, 13, 6, 1], ['#0f3546', 6, 14, 4, 1],
        ['#ffc83d', 5, 2, 6, 10], ['#ffc83d', 3, 4, 10, 6], ['#ffc83d', 4, 3, 8, 8],
        ['#1c1919', 5, 3, 6, 8], ['#1c1919', 4, 4, 8, 6],
        ['#78716c', 5, 5, 2, 2], ['#d6d3d1', 5, 5, 1, 1],
    ]) block(g, color, x, y, w, h);
}

const DRIFT = [0, 1, 2, 3, 4, 3, 2, 1];

/** `frame` rocks every wave along by a pixel, each in its own rhythm. */
export function drawWater(g, width, height, frame = 0) {
    g.clearRect(0, 0, width, height);

    for (let y = 0; y < height; y += 7) {
        for (let x = 0; x < width; x++) {
            const hash = (x * 31 + y * 57) % 97;
            if (hash >= 3) continue;

            const dy = (hash * 2) % 6;
            const beat = (frame + x + y) % DRIFT.length;
            const left = x + DRIFT[beat];
            const length = beat === 0 ? 3 : 5;
            block(g, '#3b82a0', left, y + dy, length, 1);
            block(g, '#174b62', left + 1, y + 1 + dy, length - 1, 1);
        }
    }
}

function drawRaft(g, width, flag) {
    for (let i = 0; i < 4; i++) {
        block(g, '#2b1a10', 2, 2 + i * 3, width - 4, 3);
        block(g, i % 2 ? '#8a5a30' : '#9c6a3a', 3, 2 + i * 3, width - 6 - (i % 2), 2);
        block(g, '#b98650', 3, 2 + i * 3, width - 7, 1);
    }

    for (const x of [6, width - 9]) block(g, '#d8c08a', x, 2, 2, 12);
    block(g, '#5b3a1e', width / 2 - 1, 6, 3, 3);
    drawSail(g, width / 2 - 3, 3, 10, flag);
}

function drawHull(g, width, length, flag) {
    for (let x = 0; x < width; x++) {
        const t = x / (width - 1);
        let half = 6.4;
        if (t > 0.72) half = 6.4 * Math.sqrt(Math.max(0, 1 - ((t - 0.72) / 0.29) ** 2));
        if (t < 0.1) half = 4.6 + t * 18;
        half = Math.round(half);

        if (half < 1) {
            block(g, '#2b1a10', x, 7, 1, 2);
            continue;
        }

        block(g, '#2b1a10', x, 8 - half, 1, half * 2);
        if (half > 1) {
            block(g, '#6f4322', x, 9 - half, 1, half * 2 - 2);
            block(g, '#a8703f', x, 9 - half);
            block(g, '#4e2d16', x, 6 + half);
        }
        if (half > 3) {
            block(g, x % 5 === 0 ? '#7f532c' : '#96663a', x, 11 - half, 1, half * 2 - 6);
            block(g, '#b07c49', x, 8);
        }
    }

    block(g, '#5b3a1e', 2, 5, 5, 6);
    block(g, '#c79a5b', 3, 6, 3, 4);
    block(g, '#2b1a10', width - 3, 7, 3, 2);

    for (let x = 12; x < width - 16; x += 9) {
        block(g, '#1b1b1f', x, 1, 3, 2);
        block(g, '#1b1b1f', x, 13, 3, 2);
        block(g, '#55555e', x, 1, 3);
    }

    const masts = length === 4 ? [0.3, 0.52, 0.73] : [0.36, 0.66];
    masts.forEach((at, i) => {
        const front = i === masts.length - 1;
        drawSail(g, Math.round(width * at), front ? 3 : 1, front ? 10 : 14, flag);
    });
}

/** Grey, darker and with holes in it: the ship as it lies on the bottom. */
function wreck(g, width) {
    const image = g.getImageData(0, 0, width, CELL);
    const { data } = image;

    for (let i = 0; i < data.length; i += 4) {
        if (!data[i + 3]) continue;

        const light = (data[i] + data[i + 1] + data[i + 2]) / 3;
        const x = (i / 4) % width;
        const y = Math.floor(i / 4 / width);
        data[i] = light * 0.35 + 14;
        data[i + 1] = light * 0.42 + 26;
        data[i + 2] = light * 0.45 + 34;
        if ((x * 7 + y * 13) % 11 < 2 || Math.abs(x - width * 0.45 - (y - 8) * 0.5) < 2) data[i + 3] = 0;
    }

    g.putImageData(image, 0, 0);
}

/**
 * Paints a ship on `canvas` and sizes it to fit. `hits` counts squares from
 * the ship's top-left one.
 */
export function paintShip(canvas, { name, length, vertical = false, hits = [], sunk = false, flag = '#c0392b' }) {
    const width = length * CELL;
    const ship = newCanvas(width, CELL);
    const g = ship.getContext('2d');

    if (name === 'RAFT') drawRaft(g, width, flag);
    else drawHull(g, width, length, flag);

    if (sunk) wreck(g, width);
    else for (const hit of hits) drawFire(g, (vertical ? length - 1 - hit : hit) * CELL, 0, 1);

    canvas.width = vertical ? CELL : width;
    canvas.height = vertical ? width : CELL;

    const out = canvas.getContext('2d');
    if (vertical) {
        out.translate(0, width);
        out.rotate(-Math.PI / 2);
    }
    out.drawImage(ship, 0, 0);
}
