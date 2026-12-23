<template>
    <!-- Sized by the caller to the card plus `pad` on each side; the flames
         start at the card's edges and burn out before they reach the canvas's own. -->
    <canvas
        ref="canvas"
        class="pointer-events-none [image-rendering:pixelated]"
        :style="{
            maskImage: `linear-gradient(to right, transparent, #000 ${pad.x}px, #000 calc(100% - ${pad.x}px), transparent), linear-gradient(to bottom, transparent, #000 ${pad.top}px)`,
            maskComposite: 'intersect',
        }"
        aria-hidden="true"
    />
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    // Space in px between the canvas edge and the card it sits behind.
    pad: { type: Object, default: () => ({ x: 28, top: 112, bottom: 0 }) },
    // Size in px of one fire pixel.
    cell: { type: Number, default: 4 },
    // The login screen's braziers flicker slowly; 24 looked frantic next to them.
    fps: { type: Number, default: 12 },
});

const canvas = ref(null);

// The classic doom-fire palette, black through red and orange to pale yellow.
const STOPS = [
    [7, 7, 7], [31, 7, 7], [47, 15, 7], [71, 15, 7], [87, 23, 7], [103, 31, 7], [119, 31, 7], [143, 39, 7],
    [159, 47, 7], [175, 63, 7], [191, 71, 7], [199, 71, 7], [223, 79, 7], [223, 87, 7], [223, 87, 7], [215, 95, 7],
    [215, 103, 15], [207, 111, 15], [207, 119, 15], [207, 127, 15], [207, 135, 23], [199, 135, 23], [199, 143, 23],
    [199, 151, 31], [191, 159, 31], [191, 159, 31], [191, 167, 39], [191, 167, 39], [191, 175, 47], [183, 175, 47],
    [183, 183, 47], [183, 183, 55], [207, 207, 111], [223, 223, 159], [239, 239, 199],
];
const MAX = STOPS.length - 1;
// Cool cells fade out, so the flames sit on the page rather than on a black box.
const PALETTE = STOPS.map(([r, g, b], i) => [r, g, b, Math.round(((i / MAX) ** 1.5) * 220)]);

let frame = 0;
let observer = null;
let resizer = null;

onMounted(() => {
    const el = canvas.value;
    const ctx = el.getContext('2d');
    let cols = 0;
    let rows = 0;
    let heat = new Uint8Array(0);
    let image = null;
    let card = null;
    const wide = window.matchMedia('(min-width: 640px)');

    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    // 0 to 1 while the fire catches: it lights at the bottom of the card,
    // climbs the sides and only then reaches the top, like the login braziers.
    let lit = still ? 1 : 0;

    const ignite = (x, y, strength) => {
        heat[y * cols + x] = Math.round(MAX * strength);
    };

    let t = 0;
    const step = () => {
        const { left, right, top, bottom } = card;
        t++;
        // Each cell pulls from a neighbour below. Pushing upward instead lets
        // the last writer in a row win, which made the whole fire lean one
        // way. The pull favours the side nearer the card, mirrored about the
        // middle, so the flames curl outwards on both sides alike.
        const middle = (cols - 1) / 2;
        for (let y = 0; y < rows - 1; y++) {
            for (let x = 0; x < cols; x++) {
                const roll = Math.random();
                const inward = x < middle ? 1 : -1;
                const offset = roll < 0.45 ? inward : roll < 0.8 ? 0 : -inward;
                const below = Math.min(cols - 1, Math.max(0, x + offset));
                const source = heat[(y + 1) * cols + below];
                heat[y * cols + x] = Math.max(0, source - (Math.random() < 0.7 ? 1 : 0));
            }
        }

        // Behind the card nothing shows, and nothing should rise out of it either.
        for (let y = top + 1; y <= bottom; y++) heat.fill(0, y * cols + left + 1, y * cols + right);

        // Hottest at the bottom of the card, so the sides burn upwards
        // instead of throwing a short flame sideways from every row.
        // On a phone the card runs edge to edge, so the sides would only show
        // as a few stray pixels in the bottom corners.
        for (let y = top; y <= bottom && wide.matches; y++) {
            const rise = (y - top) / Math.max(1, bottom - top);
            if (rise < 1 - lit * 1.4) continue;
            ignite(left, y, (0.5 + 0.5 * rise) * (0.8 + Math.random() * 0.2) * Math.min(1, lit * 1.5));
            ignite(right, y, (0.5 + 0.5 * rise) * (0.8 + Math.random() * 0.2) * Math.min(1, lit * 1.5));
        }
        // Along the top the heat wanders, so it burns in tongues instead of one even band.
        for (let x = left + 1; x < right; x++) {
            const wave = (Math.sin(x * 0.09 + t * 0.05) + Math.sin(x * 0.09 - t * 0.05)) / 2;
            ignite(x, top, Math.max(0, 0.25 + 0.5 * wave) * Math.max(0, (lit - 0.6) / 0.4));
        }
    };

    const paint = () => {
        const data = image.data;
        for (let i = 0; i < heat.length; i++) {
            const [r, g, b, a] = PALETTE[heat[i]];
            data[i * 4] = r;
            data[i * 4 + 1] = g;
            data[i * 4 + 2] = b;
            data[i * 4 + 3] = a;
        }
        ctx.putImageData(image, 0, 0);
    };

    const setup = () => {
        cols = Math.max(1, Math.round(el.clientWidth / props.cell));
        rows = Math.max(1, Math.round(el.clientHeight / props.cell));
        el.width = cols;
        el.height = rows;
        heat = new Uint8Array(cols * rows);
        image = ctx.createImageData(cols, rows);
        card = {
            left: Math.round(props.pad.x / props.cell),
            right: cols - Math.round(props.pad.x / props.cell) - 1,
            top: Math.round(props.pad.top / props.cell),
            bottom: rows - Math.round(props.pad.bottom / props.cell) - 1,
        };
        if (lit === 1) for (let i = 0; i < rows; i++) step();
        paint();
    };

    setup();
    resizer = new ResizeObserver(() => {
        if (Math.round(el.clientWidth / props.cell) !== cols || Math.round(el.clientHeight / props.cell) !== rows) setup();
    });
    resizer.observe(el);

    if (still) return;

    let visible = false;
    let last = 0;
    const tick = (now) => {
        if (!visible) return;
        frame = requestAnimationFrame(tick);
        if (now - last < 1000 / props.fps) return;
        last = now;
        lit = Math.min(1, lit + 1 / (props.fps * 2));
        step();
        paint();
    };

    observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        cancelAnimationFrame(frame);
        if (visible) frame = requestAnimationFrame(tick);
    });
    observer.observe(el);
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
    resizer?.disconnect();
});
</script>
