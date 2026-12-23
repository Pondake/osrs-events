<template>
    <battle-sea :size="8" :ships="SHIPS" :shots="shots" flag="#2d6cc0" />
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import { cellsOf } from '@/Support/battleship';

/** A sea that is being shot at, as an example of the format. */
const props = defineProps({
    still: { type: Boolean, default: false },
});

const SHIPS = [
    { name: 'SLOOP', length: 4, position: 10, vertical: false },
    { name: 'SKIFF', length: 3, position: 30, vertical: true },
    { name: 'LONGBOAT', length: 3, position: 32, vertical: true },
    { name: 'RAFT', length: 2, position: 43, vertical: false },
].map((ship) => ({ ...ship, shown: true }));

const TARGETS = [27, 11, 12, 6, 51, 43, 44, 24, 30, 38, 46, 57];
const START = 3;

const taken = new Set(SHIPS.flatMap((ship) => cellsOf(ship, 8)));
const fired = ref(props.still ? 8 : START);
const shots = computed(() => TARGETS.slice(0, fired.value).map((position) => ({ position, result: taken.has(position) ? 'HIT' : 'MISS' })));

let timer = null;

onMounted(() => {
    if (props.still) return;

    timer = setInterval(() => (fired.value = fired.value < TARGETS.length ? fired.value + 1 : START), 1400);
});
onBeforeUnmount(() => clearInterval(timer));
</script>
