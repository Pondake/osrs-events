<template>
    <canvas ref="canvas" :width="cols" :height="rows" class="pointer-events-none [image-rendering:pixelated] [mask-image:linear-gradient(to_top,transparent,#000_15%)]" aria-hidden="true" />
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    cols: { type: Number, default: 186 },
    rows: { type: Number, default: 100 },
    // How hot the source row is across the width, 0 to 1, as [position, heat]
    // stops. The default burns at the two edges only, so the flames climb the
    // sides of whatever sits in front.
    source: { type: Array, default: () => [[0, 1], [0.05, 1], [0.09, 0], [0.91, 0], [0.95, 1], [1, 1]] },
    fps: { type: Number, default: 24 },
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

let frame = 0;
let observer = null;

onMounted(() => {
    const ctx = canvas.value.getContext('2d');
    const { cols, rows } = props;
    const heat = new Uint8Array(cols * rows);
    const image = ctx.createImageData(cols, rows);

    // Cooler cells fade to transparent so the flames sit on the page, not on a black box.
    const palette = STOPS.map(([r, g, b], i) => [r, g, b, Math.round(((i / MAX) ** 1.6) * 210)]);

    const sourceAt = (x) => {
        const t = x / (cols - 1);
        const stops = props.source;
        for (let i = 1; i < stops.length; i++) {
            if (t <= stops[i][0]) {
                const [t0, h0] = stops[i - 1];
                const [t1, h1] = stops[i];
                return h0 + (h1 - h0) * ((t - t0) / (t1 - t0 || 1));
            }
        }
        return stops[stops.length - 1][1];
    };

    const seed = () => {
        for (let x = 0; x < cols; x++) {
            const h = sourceAt(x);
            heat[(rows - 1) * cols + x] = Math.random() < h ? Math.round(MAX * (0.6 + 0.4 * h)) : Math.round(MAX * h * 0.5);
        }
    };

    const step = () => {
        seed();
        for (let y = 1; y < rows; y++) {
            for (let x = 0; x < cols; x++) {
                const from = y * cols + x;
                const drift = Math.floor(Math.random() * 3) - 1;
                const to = from - cols + drift;
                if (to >= 0) heat[to] = Math.max(0, heat[from] - (Math.random() < 0.6 ? 1 : 0));
            }
        }
    };

    const paint = () => {
        const data = image.data;
        for (let i = 0; i < heat.length; i++) {
            const [r, g, b, a] = palette[heat[i]];
            data[i * 4] = r;
            data[i * 4 + 1] = g;
            data[i * 4 + 2] = b;
            data[i * 4 + 3] = a;
        }
        ctx.putImageData(image, 0, 0);
    };

    // Warm it up so the first frame is already a fire, not a line.
    for (let i = 0; i < rows * 2; i++) step();
    paint();

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    let visible = false;
    let last = 0;
    const tick = (now) => {
        if (!visible) return;
        frame = requestAnimationFrame(tick);
        if (now - last < 1000 / props.fps) return;
        last = now;
        step();
        paint();
    };

    observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        cancelAnimationFrame(frame);
        if (visible) frame = requestAnimationFrame(tick);
    });
    observer.observe(canvas.value);
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
});
</script>
