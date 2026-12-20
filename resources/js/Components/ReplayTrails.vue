<template>
    <svg class="board-route-overlay" viewBox="0 0 100 100" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <g
            v-for="trail in drawn"
            :key="trail.id"
            :transform="`translate(${trail.offset} ${trail.offset})`"
            :style="{ '--trail': trail.color }"
            :class="activeId && trail.id !== activeId ? 'opacity-45' : ''"
            fill="none"
            stroke-linecap="round"
            stroke-linejoin="round"
        >
            <path
                v-for="leg in trail.legs"
                :key="leg.key"
                :d="pathData(leg.points)"
                class="replay-trail"
                :class="leg.kind === 'walk' ? '' : 'replay-trail--jump'"
                vector-effect="non-scaling-stroke"
            />
        </g>
    </svg>
</template>

<script setup>
import { computed } from 'vue';

import { pathData, routeGeometry } from '@/Support/boardRoute';

const props = defineProps({
    // [{ id, color, moves }], one per piece, holding only the moves replayed so far.
    trails: { type: Array, required: true },
    cols: { type: Number, required: true },
    activeId: { type: String, default: null },
});

// Pieces that walk the same tiles would draw one line over another, so each
// trail sits a little off centre.
const drawn = computed(() => {
    const cell = 100 / props.cols;

    return props.trails.map((trail, i) => ({
        id: trail.id,
        color: trail.color,
        offset: ((i % 5) - 2) * cell * 0.07,
        legs: routeGeometry(trail.moves, props.cols).legs,
    }));
});
</script>
