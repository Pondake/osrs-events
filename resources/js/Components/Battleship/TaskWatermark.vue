<template>
    <div class="pointer-events-none absolute inset-0 grid" :style="{ gridTemplateColumns: `repeat(${size}, minmax(0, 1fr))` }" aria-hidden="true" data-watermark>
        <span v-for="(icon, i) in spread" :key="i" class="grid aspect-square min-w-0 place-items-center">
            <img
                v-if="icon"
                :src="icon"
                alt=""
                class="size-[52%] object-contain mix-blend-luminosity transition-opacity duration-700 [image-rendering:pixelated]"
                :class="moving.has(i) ? 'opacity-0' : 'opacity-35'"
                draggable="false"
            />
        </span>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * The tasks in play, faint on the water. They keep trading places: which
 * square a task lands on is only drawn at the start.
 */
const props = defineProps({
    size: { type: Number, required: true },
    icons: { type: Array, required: true },
});

const spread = ref([]);
const moving = ref(new Set());
const pick = (count) => Math.floor(Math.random() * count);

watch(() => props.icons.join(), () => {
    const cells = Array.from({ length: props.size * props.size }, (_, i) => props.icons[i] ?? null);

    for (let i = cells.length - 1; i > 0; i--) {
        const j = pick(i + 1);
        [cells[i], cells[j]] = [cells[j], cells[i]];
    }
    spread.value = cells;
}, { immediate: true });

let timer = null;
let landing = null;

function trade() {
    if (document.hidden || spread.value.length < 6) return;

    const cells = new Set();
    while (cells.size < 6) cells.add(pick(spread.value.length));
    moving.value = cells;

    landing = setTimeout(() => {
        const places = [...cells];
        const next = [...spread.value];
        places.forEach((place, i) => (next[place] = spread.value[places[(i + 1) % places.length]]));
        spread.value = next;
        moving.value = new Set();
    }, 750);
}

onMounted(() => {
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(trade, 3000);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearTimeout(landing);
});
</script>
