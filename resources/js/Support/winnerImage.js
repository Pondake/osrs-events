import { trans } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';
import { formatShort, toMoment } from '@/Support/eventTime';

const W = 1200;
const H = 630;
const GAME = '"RuneScape Bold 12"';
const SERIF = '"Cinzel Variable", Georgia, serif';
const SANS = '"Instrument Sans", system-ui, sans-serif';

// Same rects as AppLogo.vue, on its 16-unit grid.
const LOGO = [
    [1, 9, 1, 4, '#c15c1f'], [2, 9, 1, 1, '#c15c1f'], [2, 12, 1, 1, '#c15c1f'],
    [3, 7, 5, 8, '#e0762f'], [3, 7, 1, 8, '#f09a4e'], [3, 14, 5, 1, '#b4501a'], [3, 4, 5, 2, '#ffcf5c'],
    [15, 9, 1, 4, '#9a721e'], [14, 9, 1, 1, '#9a721e'], [14, 12, 1, 1, '#9a721e'],
    [9, 7, 5, 8, '#d4a33e'], [9, 7, 1, 8, '#eec257'], [9, 14, 5, 1, '#9a721e'], [9, 4, 5, 2, '#f2d894'],
    [7, 1, 2, 2, '#ffcf5c'], [4, 2, 1, 1, '#e0762f'], [11, 2, 1, 1, '#d4a33e'],
];

const RING = { 1: '#fbbf24', 2: '#d4d4d8', 3: '#b45309' };

function loadImage(url) {
    if (!url) return Promise.resolve(null);

    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

function fit(ctx, text, max) {
    if (ctx.measureText(text).width <= max) return text;

    let cut = text;
    while (cut.length > 1 && ctx.measureText(`${cut}…`).width > max) cut = cut.slice(0, -1);

    return `${cut}…`;
}

function initials(label) {
    return label.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');
}

function avatar(ctx, img, label, x, y, size, ring) {
    ctx.save();
    ctx.beginPath();
    ctx.arc(x + size / 2, y + size / 2, size / 2, 0, Math.PI * 2);
    ctx.closePath();
    ctx.fillStyle = '#2e2926';
    ctx.fill();
    ctx.clip();
    if (img) {
        ctx.drawImage(img, x, y, size, size);
    } else {
        ctx.fillStyle = '#d6d3d1';
        ctx.font = `600 ${Math.round(size * 0.38)}px ${SANS}`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(initials(label), x + size / 2, y + size / 2 + 2);
    }
    ctx.restore();

    ctx.beginPath();
    ctx.arc(x + size / 2, y + size / 2, size / 2 + 3, 0, Math.PI * 2);
    ctx.lineWidth = size > 100 ? 8 : 5;
    ctx.strokeStyle = ring;
    ctx.stroke();
}

// The game's interface frame: dark outer line, light bevel, dark inner line.
function frame(ctx, x, y, w, h) {
    ctx.fillStyle = '#100d0b';
    ctx.fillRect(x - 6, y - 6, w + 12, h + 12);
    ctx.fillStyle = '#5b5142';
    ctx.fillRect(x - 3, y - 3, w + 6, h + 6);
    ctx.fillStyle = '#231e19';
    ctx.fillRect(x, y, w, h);
    ctx.fillStyle = '#2c261f';
    ctx.fillRect(x + 3, y + 3, w - 6, h - 6);
}

function shadowText(ctx, text, x, y, colour, offset = 3) {
    ctx.fillStyle = '#000';
    ctx.fillText(text, x + offset, y + offset);
    ctx.fillStyle = colour;
    ctx.fillText(text, x, y);
}

async function draw(canvas, { eventTitle, places, finishedAt }, withPictures) {
    const ctx = canvas.getContext('2d');
    const pictures = withPictures ? await Promise.all(places.slice(0, 3).map((place) => loadImage(place.avatarUrl))) : [];

    const glow = ctx.createRadialGradient(W / 2, 250, 40, W / 2, 250, 700);
    glow.addColorStop(0, '#4a3511');
    glow.addColorStop(1, '#1c1917');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, H);

    // Header: the mark and the wordmark, as in the site header.
    LOGO.forEach(([x, y, w, h, colour]) => {
        ctx.fillStyle = colour;
        ctx.fillRect(56 + x * 4, 40 + y * 4, w * 4, h * 4);
    });
    ctx.imageSmoothingEnabled = false;
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'left';
    ctx.font = `36px ${GAME}`;
    shadowText(ctx, 'OSRS Events', 136, 88, '#ffffff');

    ctx.textAlign = 'right';
    ctx.font = `600 26px ${SERIF}`;
    ctx.fillStyle = '#d6d3d1';
    ctx.fillText(fit(ctx, eventTitle, 560), W - 56, 84);

    // The panel.
    const px = 56;
    const py = 150;
    const pw = W - 112;
    const ph = 370;
    frame(ctx, px, py, pw, ph);

    const winner = places[0];
    avatar(ctx, pictures[0], winner.label, px + 50, py + 85, 200, RING[1]);

    const tx = px + 290;
    const tw = pw - 290 - 40;
    ctx.textAlign = 'left';
    ctx.font = `48px ${GAME}`;
    shadowText(ctx, trans('events.winner_congrats'), tx, py + 105, '#fbbf24');

    ctx.font = `900 64px ${SERIF}`;
    shadowText(ctx, fit(ctx, winner.label, tw), tx, py + 190, '#ffffff', 2);

    ctx.font = `500 28px ${SANS}`;
    ctx.fillStyle = '#d6d3d1';
    const when = toMoment(finishedAt);
    const line = when
        ? trans('events.winner_image_won_on', { event: eventTitle, when: formatShort(when) })
        : trans('events.winner_image_won', { event: eventTitle });
    ctx.fillText(fit(ctx, line, tw), tx, py + 242);

    let rx = tx;
    places.slice(1, 3).forEach((place, index) => {
        avatar(ctx, pictures[index + 1], place.label, rx, py + 280, 48, RING[place.rank]);
        ctx.font = `28px ${GAME}`;
        shadowText(ctx, ordinal(place.rank), rx + 64, py + 314, '#fbbf24', 2);
        const labelX = rx + 64 + ctx.measureText(ordinal(place.rank)).width + 12;
        ctx.font = `600 26px ${SANS}`;
        ctx.fillStyle = '#ffffff';
        const name = fit(ctx, place.label, 260);
        ctx.fillText(name, labelX, py + 313);
        rx = labelX + ctx.measureText(name).width + 48;
    });

    // Footer.
    ctx.font = `28px ${GAME}`;
    ctx.textAlign = 'left';
    shadowText(ctx, 'osrs-events.com', 56, H - 52, '#fbbf24', 2);
    ctx.textAlign = 'right';
    ctx.font = `500 24px ${SANS}`;
    ctx.fillStyle = '#a8a29e';
    ctx.fillText(trans('events.winner_image_tagline'), W - 56, H - 54);
}

function toBlob(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('Empty canvas'))), 'image/png');
    });
}

/**
 * A 1200×630 PNG of the result, branded for sharing. Avatars come from
 * Discord's CDN; if one of them refuses CORS the canvas is tainted, so the
 * image is drawn again with initials instead of failing.
 */
export async function renderWinnerImage(data) {
    await Promise.all([
        document.fonts.load(`48px ${GAME}`),
        document.fonts.load(`900 64px ${SERIF}`),
        document.fonts.load(`500 28px ${SANS}`),
    ]).catch((error) => console.error(error));

    for (const withPictures of [true, false]) {
        const canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = H;
        await draw(canvas, data, withPictures);

        try {
            return await toBlob(canvas);
        } catch (error) {
            if (!withPictures) throw error;
            console.error(error);
        }
    }

    throw new Error('Could not draw the result image');
}
