<template>
    <sea-frame ref="frame">
        <pixel-art
            v-for="ship in visibleShips"
            :key="ship.name"
            :ship="ship"
            class="absolute pointer-events-none"
            :style="boxOf(ship, size)"
            :data-ship="ship.name"
        />

        <div class="absolute inset-0 grid" :style="{ gridTemplateColumns: `repeat(${size}, minmax(0, 1fr))` }">
            <component
                :is="squares.length ? 'button' : 'span'"
                v-for="cell in cells"
                :key="cell.position"
                :type="squares.length ? 'button' : undefined"
                class="relative grid place-items-center min-w-0 aspect-square shadow-[inset_0_0_0_1px_#0f3546] outline-none"
                :class="cell.classes"
                :data-square="cell.coordinate"
                :data-result="cell.result"
                :data-tile-position="squares.length ? cell.position : undefined"
                :aria-label="squares.length ? cell.title : undefined"
                :aria-pressed="squares.length ? cell.position === selected : undefined"
                @click="squares.length && emit('select', cell.position)"
                @contextmenu="squares.length && emit('menu', $event, cell.position)"
                @pointerenter="squares.length && $event.pointerType === 'mouse' && emit('hover', cell.position)"
                @pointerleave="squares.length && emit('hover', null)"
            >
                <template v-if="cell.square && !cell.mark && !cell.result">
                    <img v-if="cell.square.iconUrl" :src="cell.square.iconUrl" alt="" class="absolute inset-[21%] size-[58%] object-contain [image-rendering:pixelated]" draggable="false" />
                    <u-icon v-else :name="editing && !cell.square.label ? 'i-lucide-plus' : 'i-lucide-scroll-text'" class="text-[#cfe6ef]" :class="editing && !cell.square.label ? 'size-[34%] opacity-60' : 'size-[42%]'" />
                </template>
                <pixel-art v-if="cell.mark" :kind="cell.mark" class="absolute inset-0 size-full pointer-events-none" />
                <span
                    v-if="squares.length && !editing"
                    class="absolute left-1 top-0.5 text-[11px] font-semibold leading-tight text-[#e3f1f6] sm:text-xs"
                    :class="cell.position === selected ? '' : 'max-sm:hidden'"
                    aria-hidden="true"
                >{{ cell.coordinate }}</span>
            </component>
        </div>
    </sea-frame>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import PixelArt from '@/Components/Battleship/PixelArt.vue';
import SeaFrame from '@/Components/Battleship/SeaFrame.vue';
import { boxOf, cellsOf, coordinate, isPlaced } from '@/Support/battleship';
import { CELL, drawBoom, drawSplash } from '@/Support/battleshipArt';

/** One team's waters: the ships that may be seen and the shots fired into them. */
const props = defineProps({
    size: { type: Number, required: true },
    ships: { type: Array, default: () => [] },
    shots: { type: Array, default: () => [] },
    // With tasks every square is a button.
    squares: { type: Array, default: () => [] },
    selected: { type: Number, default: null },
    // Before the start: the squares are a list of tasks to fill, without a place of their own yet.
    editing: { type: Boolean, default: false },
    // The square pointed at in the task list.
    hovered: { type: Number, default: null },
    near: { type: Set, default: () => new Set() },
    flag: { type: String, default: '#c0392b' },
});

const emit = defineEmits(['select', 'hover', 'menu']);

const frame = ref(null);
// Shots on their way: they count as open water until they come down.
const flying = ref(new Set());

const shotAt = computed(() => new Map(props.shots.map((shot) => [shot.position, shot])));
const squareAt = computed(() => new Map(props.squares.map((square) => [square.position, square])));

const visibleShips = computed(() => props.ships.filter(isPlaced).map((ship) => {
    const own = cellsOf(ship, props.size);
    const landed = own.map((position, i) => (shotAt.value.get(position)?.result === 'HIT' && !flying.value.has(position) ? i : -1)).filter((i) => i >= 0);

    return { ...ship, hits: landed, sunk: landed.length === ship.length, flag: props.flag };
}).filter((ship) => ship.shown || ship.sunk));

const covered = computed(() => new Set(visibleShips.value.flatMap((ship) => cellsOf(ship, props.size))));

const cells = computed(() => Array.from({ length: props.size * props.size }, (_, position) => {
    const shot = flying.value.has(position) ? null : (shotAt.value.get(position) ?? null);
    const result = shot?.result ?? null;
    const square = squareAt.value.get(position) ?? null;
    const name = coordinate(position, props.size);
    const state = result === 'HIT' ? 'hit' : result === 'MISS' ? 'miss' : shot ? 'pending' : null;

    return {
        position,
        square,
        result,
        coordinate: name,
        // A ship that can be seen burns by itself.
        mark: state === 'hit' && covered.value.has(position) ? null : state,
        title: [
            `${props.editing ? trans('battleship.task_n', { n: position + 1 }) : name}: ${square?.label ?? trans('battleship.square_empty')}`,
            state === 'pending' ? trans('battleship.square_pending') : state ? trans(`battleship.square_taken_${state}`) : null,
        ].filter(Boolean).join('. '),
        classes: [
            props.squares.length ? 'focus-visible:z-10 focus-visible:shadow-[inset_0_0_0_3px_#fff]' : '',
            props.squares.length && !result ? 'cursor-pointer bg-[#17465b]/75 hover:bg-[#2a6b86]/85' : '',
            props.near.has(position) && !shot ? 'bg-[#6d6030]/70! shadow-[inset_0_0_0_1px_#ffd35a]!' : '',
            position === props.hovered ? 'shadow-[inset_0_0_0_3px_#fff]!' : '',
            position === props.selected ? 'shadow-[inset_0_0_0_3px_var(--ui-primary)]!' : '',
        ],
    };
}));

let known = null;

watch(() => props.shots, (shots) => {
    const landed = shots.filter((shot) => shot.result);
    const fresh = known === null ? [] : landed.filter((shot) => !known.has(shot.position));
    known = new Set(landed.map((shot) => shot.position));

    if (typeof window === 'undefined' || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    if (!frame.value?.$el.offsetParent) return;

    fresh.slice(-3).forEach(fly);
}, { immediate: true });

const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function fly({ position, result }) {
    flying.value = new Set(flying.value).add(position);
    const sea = frame.value.$el;
    const cell = sea.clientWidth / props.size;
    const x = (position % props.size) * cell;
    const y = Math.floor(position / props.size) * cell;
    const ball = document.createElement('span');
    const burst = document.createElement('canvas');

    try {
        ball.className = 'absolute left-0 top-0 z-20 size-3.5 rounded-[3px] bg-stone-950 shadow-[inset_3px_3px_0_#666]';
        sea.append(ball);
        const target = [x + cell / 2 - 7, y + cell / 2 - 7];
        const from = [sea.clientWidth / 2, sea.clientHeight];
        await ball.animate([
            { transform: `translate(${from[0]}px, ${from[1]}px)` },
            { transform: `translate(${(from[0] + target[0]) / 2}px, ${(from[1] + target[1]) / 2 - cell}px) scale(2.4)`, offset: 0.5 },
            { transform: `translate(${target[0]}px, ${target[1]}px) scale(.8)` },
        ], { duration: 650 }).finished;
        ball.remove();

        burst.width = CELL;
        burst.height = CELL;
        burst.className = 'absolute z-20 [image-rendering:pixelated]';
        Object.assign(burst.style, { left: `${x}px`, top: `${y}px`, width: `${cell}px`, height: `${cell}px` });
        sea.append(burst);
        const g = burst.getContext('2d');

        for (let i = 0; i < (result === 'HIT' ? 4 : 3); i++) {
            g.clearRect(0, 0, CELL, CELL);
            if (result === 'HIT') drawBoom(g, i);
            else drawSplash(g, i);
            await pause(85);
        }
    } catch (error) {
        console.error(error);
    } finally {
        ball.remove();
        burst.remove();
        const left = new Set(flying.value);
        left.delete(position);
        flying.value = left;
    }
}
</script>
