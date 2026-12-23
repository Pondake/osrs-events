<template>
    <!-- Sits on the card's top edge; every few seconds a pixel loot beam,
         like RuneLite's over a valuable drop, rises out of it and fades. -->
    <canvas ref="canvas" class="pointer-events-none [image-rendering:pixelated]" aria-hidden="true" />
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    cell: { type: Number, default: 4 },
    fps: { type: Number, default: 12 },
    // RuneLite's colour for the most valuable tier.
    color: { type: Array, default: () => [170, 90, 255] },
});

const canvas = ref(null);

// Alpha steps rather than a smooth ramp, so the beam reads as pixels.
const STEPS = [0, 0.12, 0.24, 0.4, 0.6];

let frame = 0;
let observer = null;
let resizer = null;

onMounted(() => {
    const el = canvas.value;
    const ctx = el.getContext('2d');
    let cols = 0;
    let rows = 0;
    let image = null;
    const beams = [];
    let untilNext = 6;

    const setup = () => {
        cols = Math.max(1, Math.round(el.clientWidth / props.cell));
        rows = Math.max(1, Math.round(el.clientHeight / props.cell));
        el.width = cols;
        el.height = rows;
        image = ctx.createImageData(cols, rows);
    };

    const spawn = () => {
        const width = 4 + Math.floor(Math.random() * 4);
        beams.push({
            x: 6 + Math.floor(Math.random() * Math.max(1, cols - 12 - width)),
            width,
            height: Math.round(rows * (0.6 + Math.random() * 0.4)),
            age: 0,
            life: props.fps * (3 + Math.random() * 1.5),
            sparks: [],
        });
    };

    const step = () => {
        if (--untilNext <= 0 && beams.length < 2) {
            spawn();
            untilNext = Math.round(props.fps * (3 + Math.random() * 4));
        }
        for (const beam of beams) {
            beam.age++;
            if (Math.random() < 0.5) beam.sparks.push({ x: beam.x + Math.floor(Math.random() * beam.width), y: rows - 1 });
            beam.sparks = beam.sparks.map((s) => ({ ...s, y: s.y - 1 })).filter((s) => s.y >= 0);
        }
        for (let i = beams.length - 1; i >= 0; i--) if (beams[i].age > beams[i].life) beams.splice(i, 1);
    };

    const paint = () => {
        const data = image.data;
        data.fill(0);
        const dark = document.documentElement.classList.contains('dark');
        const strength = dark ? 1 : 0.6;
        const [r, g, b] = props.color;

        const put = (x, y, alpha, white = 0) => {
            if (x < 0 || x >= cols || y < 0 || y >= rows) return;
            const i = (y * cols + x) * 4;
            const a = Math.round(alpha * strength * 255);
            if (a <= data[i + 3]) return;
            data[i] = r + (255 - r) * white;
            data[i + 1] = g + (255 - g) * white;
            data[i + 2] = b + (255 - b) * white;
            data[i + 3] = a;
        };

        for (const beam of beams) {
            const t = beam.age / beam.life;
            const grow = Math.min(1, t / 0.12);
            const fade = t > 0.7 ? 1 - (t - 0.7) / 0.3 : 1;
            const reach = Math.round(beam.height * grow);
            for (let dy = 0; dy < reach; dy++) {
                const y = rows - 1 - dy;
                const along = 1 - dy / beam.height;
                for (let dx = -1; dx <= beam.width; dx++) {
                    const edge = dx < 0 || dx === beam.width;
                    const level = Math.round(along * fade * (edge ? 2 : 4));
                    put(beam.x + dx, y, STEPS[Math.max(0, Math.min(4, level))]);
                }
            }
            for (const spark of beam.sparks) {
                if (rows - 1 - spark.y < reach) put(spark.x, spark.y, 0.85 * fade, 0.6);
            }
        }
        ctx.putImageData(image, 0, 0);
    };

    setup();
    resizer = new ResizeObserver(setup);
    resizer.observe(el);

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
    observer.observe(el);
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
    resizer?.disconnect();
});
</script>
