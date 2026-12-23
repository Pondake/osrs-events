<template>
    <div class="relative overflow-hidden rounded-lg bg-[#1f5a73]" :style="{ aspectRatio: `${COLS} / 3` }">
        <pixel-art kind="water" :width="COLS * CELL" :height="3 * CELL" class="absolute inset-0 size-full" />
        <div class="absolute inset-0" :style="grid" />
        <template v-for="ship in ships" :key="ship.name">
            <pixel-art :ship="ship" class="absolute" :style="{ left: across(ship.at), top: `${100 / 3}%`, width: across(ship.length), height: `${100 / 3}%` }" />
            <span class="absolute grid place-items-center text-[11px] font-semibold leading-none text-[#e3f1f6] sm:text-xs" :style="{ left: across(ship.at), top: `${200 / 3}%`, width: across(ship.length), height: `${100 / 3}%` }">
                {{ $t(`battleship.ship_${ship.name.toLowerCase()}`) }}
            </span>
        </template>
    </div>
</template>

<script setup>
import PixelArt from '@/Components/Battleship/PixelArt.vue';
import { CELL } from '@/Support/battleshipArt';

/** The fleet side by side on the water, every ship as long as the squares it takes. */
const COLS = 17;
const across = (squares) => `${(squares / COLS) * 100}%`;

const ships = [
    { name: 'SLOOP', length: 4, at: 1 },
    { name: 'SKIFF', length: 3, at: 6 },
    { name: 'LONGBOAT', length: 3, at: 10 },
    { name: 'RAFT', length: 2, at: 14 },
];

const grid = {
    backgroundImage: 'linear-gradient(to right, #0f3546 1px, transparent 1px), linear-gradient(to bottom, #0f3546 1px, transparent 1px)',
    backgroundSize: `${100 / COLS}% ${100 / 3}%`,
};
</script>
