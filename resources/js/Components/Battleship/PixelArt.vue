<template>
    <canvas ref="canvas" :width="width" :height="height" class="[image-rendering:pixelated]" aria-hidden="true" />
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CELL, drawBall, drawFire, drawSplash, drawWater, paintShip } from '@/Support/battleshipArt';

/** One piece of battleship art: a mark, the water, or a ship when `ship` is given. */
const props = defineProps({
    kind: { type: String, default: 'ship' },
    ship: { type: Object, default: null },
    width: { type: Number, default: CELL },
    height: { type: Number, default: CELL },
});

const canvas = ref(null);
let frame = 0;
let timer = null;

function paint() {
    if (props.ship) {
        paintShip(canvas.value, props.ship);

        return;
    }

    const g = canvas.value.getContext('2d');
    g.clearRect(0, 0, props.width, props.height);
    if (props.kind === 'hit') drawFire(g);
    if (props.kind === 'miss') drawSplash(g);
    if (props.kind === 'pending') drawBall(g);
    if (props.kind === 'water') drawWater(g, props.width, props.height, frame);
}

onMounted(() => {
    paint();
    if (props.kind !== 'water' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    timer = setInterval(() => {
        if (document.hidden || !canvas.value?.offsetParent) return;
        frame++;
        paint();
    }, 320);
});
onBeforeUnmount(() => clearInterval(timer));
watch(() => [props.kind, JSON.stringify(props.ship)], paint, { flush: 'post' });
</script>
