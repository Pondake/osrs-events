<template>
    <svg
        class="board-route-overlay"
        viewBox="0 0 100 100"
        preserveAspectRatio="none"
        xmlns="http://www.w3.org/2000/svg"
        aria-hidden="true"
        :style="{ '--route-ms': `${duration}ms` }"
    >
        <mask :id="maskId" maskUnits="userSpaceOnUse" x="-5" y="-5" width="110" height="110">
            <path
                :d="pathData(geometry.trace)"
                pathLength="1"
                class="board-route__trace"
                fill="none"
                stroke="white"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </mask>

        <g fill="none" stroke-linecap="round" stroke-linejoin="round" :mask="`url(#${maskId})`">
            <g v-for="leg in geometry.legs" :key="leg.key" :class="leg.lap < geometry.lastLap ? 'board-route__old' : ''">
                <path :d="pathData(leg.points)" class="board-route__halo" vector-effect="non-scaling-stroke" />
                <path :d="pathData(leg.points)" :class="`board-route__${leg.kind}`" vector-effect="non-scaling-stroke" />
            </g>
        </g>

        <circle v-if="geometry.start" :cx="geometry.start.x" :cy="geometry.start.y" :r="dot * 0.7" class="board-route__start" />

        <g v-for="stop in geometry.stops" :key="stop.seq" :class="stop.lap < geometry.lastLap ? 'board-route__old' : ''">
            <g class="board-route__reveal" :style="{ animationDelay: `${revealAt(stop.reachedAt)}ms` }">
                <rect
                    :x="stop.at.x - halfWidth(stop)"
                    :y="stop.at.y - dot"
                    :width="halfWidth(stop) * 2"
                    :height="dot * 2"
                    :rx="dot"
                    class="board-route__stop"
                    :class="stop.seqs.includes(highlightSeq) ? 'board-route__stop--active' : ''"
                    vector-effect="non-scaling-stroke"
                />
                <text
                    v-if="!compact"
                    :x="stop.at.x"
                    :y="stop.at.y"
                    :font-size="dot * 1.15"
                    text-anchor="middle"
                    dominant-baseline="central"
                    class="board-route__label"
                >{{ label(stop) }}</text>
            </g>
        </g>
    </svg>
</template>

<script setup>
import { computed, useId } from 'vue';

import { pathData, routeGeometry } from '@/Support/boardRoute';

const props = defineProps({
    moves: { type: Array, required: true },
    cols: { type: Number, required: true },
    // On a phone a tile is too small for numbered stops.
    compact: { type: Boolean, default: false },
    highlightSeq: { type: Number, default: null },
});

const geometry = computed(() => routeGeometry(props.moves, props.cols));

// Longer routes take longer to follow, up to five seconds for 40 or so rolls.
const duration = computed(() => Math.min(5000, Math.max(700, props.moves.length * 120)));

// The trace eases out (easeOutQuad, the same curve as the CSS), so a stop is
// reached at the time that curve reaches its share of the length.
const revealAt = (share) => Math.round((1 - Math.sqrt(1 - Math.min(share, 1))) * duration.value);

const maskId = `route-${useId()}`;

const label = (stop) => stop.seqs.join('·');

// A pill that grows with the label, a circle for one or two digits.
const halfWidth = (stop) => (props.compact ? dot.value : Math.max(dot.value, label(stop).length * dot.value * 0.36 + dot.value * 0.3));

const dot = computed(() => (props.compact ? 1.1 : 1.7) * (7 / props.cols));
</script>
