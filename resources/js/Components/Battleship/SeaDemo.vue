<template>
    <div class="flex w-full flex-col gap-2">
        <div class="flex items-center gap-2.5 rounded-lg bg-default px-3 py-2 ring ring-default">
            <img :src="turn.icon" alt="" class="size-7 shrink-0 object-contain [image-rendering:pixelated]" />
            <div class="min-w-0 flex-1 text-left">
                <p class="truncate text-sm font-semibold text-highlighted">{{ $t(`battleship.demo_${turn.key}`) }}</p>
                <p class="truncate text-xs" :class="status.class">{{ status.text }}</p>
            </div>
            <u-icon :name="phase === 0 ? 'i-lucide-circle' : 'i-lucide-circle-check'" class="size-5 shrink-0" :class="phase === 0 ? 'text-dimmed' : 'text-success'" />
        </div>
        <battle-sea
            class="[&_button>span]:hidden"
            :size="SIZE"
            :ships="SHIPS"
            :shots="shots"
            :squares="SQUARES"
            :selected="phase < 3 ? turn.position : null"
            flag="#2d6cc0"
        />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import { cellsOf, coordinate } from '@/Support/battleship';

/** A few turns of a battle in a loop: finish a task, fire at its square, sink a ship. */
const props = defineProps({
    still: { type: Boolean, default: false },
    paused: { type: Boolean, default: false },
});

const SIZE = 8;
const SHIPS = [
    { name: 'SLOOP', length: 4, position: 10, vertical: false },
    { name: 'SKIFF', length: 3, position: 30, vertical: true },
    { name: 'LONGBOAT', length: 3, position: 32, vertical: true },
    { name: 'RAFT', length: 2, position: 43, vertical: false },
];
const TAKEN = new Map(SHIPS.flatMap((ship) => cellsOf(ship, SIZE).map((position) => [position, ship])));

const skill = (name) => `/images/osrs/skills/${name}.png`;
const boss = (name) => `/images/osrs/bosses/${name}.png`;
const ICONS = [
    skill('fishing'), boss('giant_mole'), skill('mining'), boss('vorkath'), skill('cooking'), boss('zulrah'), skill('woodcutting'),
    boss('cerberus'), skill('agility'), boss('king_black_dragon'), skill('slayer'), boss('sarachnis'), skill('hunter'),
];

const FIRED = [11, 10, 27, 43, 6, 57];
const TURNS = [
    { key: 'mining', position: 12, icon: skill('mining') },
    { key: 'fishing', position: 13, icon: skill('fishing') },
    { key: 'woodcutting', position: 37, icon: skill('woodcutting') },
    { key: 'boss', position: 44, icon: boss('kraken') },
];
const SQUARES = Array.from({ length: SIZE * SIZE }, (_, position) => ({
    position,
    label: null,
    iconUrl: TURNS.find((turn) => turn.position === position)?.icon ?? ICONS[(position * 5) % ICONS.length],
}));

// Open task, finished task, shot in flight, shot landed: how long each one shows.
const PHASES = [450, 350, 850, 650];

const index = ref(props.still ? 1 : 0);
const phase = ref(props.still ? 3 : 0);
const turn = computed(() => TURNS[index.value]);

const shots = computed(() => [...FIRED, ...TURNS.slice(0, index.value + (phase.value > 1 ? 1 : 0)).map((t) => t.position)]
    .map((position) => ({ position, result: TAKEN.has(position) ? 'HIT' : 'MISS' })));

const status = computed(() => {
    if (phase.value < 3) {
        return { text: trans(phase.value ? 'battleship.demo_fire' : 'battleship.demo_task', { coordinate: coordinate(turn.value.position, SIZE) }), class: 'text-muted' };
    }

    const ship = TAKEN.get(turn.value.position);
    if (!ship) return { text: trans('battleship.result_miss'), class: 'text-muted' };

    const sunk = cellsOf(ship, SIZE).every((position) => shots.value.some((shot) => shot.position === position));

    return {
        text: sunk ? trans('battleship.result_sunk', { ship: trans(`battleship.ship_${ship.name.toLowerCase()}`) }) : trans('battleship.result_hit'),
        class: 'font-semibold text-success',
    };
});

let timer = null;

function next() {
    if (phase.value < PHASES.length - 1) {
        phase.value++;
    } else {
        phase.value = 0;
        index.value = (index.value + 1) % TURNS.length;
    }
    schedule();
}

function schedule() {
    const last = index.value === TURNS.length - 1 && phase.value === PHASES.length - 1;
    timer = setTimeout(next, PHASES[phase.value] + (last ? 1000 : 0));
}

onMounted(() => {
    if (!props.still && !props.paused) schedule();
});
watch(() => props.paused, (paused) => {
    clearTimeout(timer);
    if (!paused && !props.still) schedule();
});
onBeforeUnmount(() => clearTimeout(timer));
</script>
