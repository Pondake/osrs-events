<template>
    <svg viewBox="0 0 100 100" aria-hidden="true" shape-rendering="crispEdges">
        <template v-if="type === 'SNAKE'">
            <g :fill="PALETTE.body" v-html="parts.trunk" />
            <g :fill="PALETTE.belly" v-html="parts.belly" />
            <g :fill="PALETTE.eye" v-html="parts.eyes" />
        </template>
        <g v-else :transform="parts.transform">
            <g :fill="PALETTE.wood" v-html="parts.base" />
            <g :fill="PALETTE.woodLight" v-html="parts.edge" />
        </g>
    </svg>
</template>

<script setup>
import { connectionBetween, jumpParts, PALETTE } from '@/Support/snakesLadders';

/** A loose snake or ladder, drawn with the same artwork as the ones on the board. */
const props = defineProps({
    type: { type: String, required: true },
});

// Outside the box: a connector stops short of the points it runs between.
const [top, bottom] = [{ x: 82, y: -14 }, { x: 18, y: 114 }];

const parts = props.type === 'SNAKE'
    ? jumpParts('SNAKE', connectionBetween(top, bottom, 62), false)
    : jumpParts('LADDER', connectionBetween(bottom, top, 62), false);
</script>
