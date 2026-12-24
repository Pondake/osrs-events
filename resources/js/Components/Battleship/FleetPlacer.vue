<template>
    <section class="grid items-start gap-4 lg:grid-cols-[minmax(0,min(58%,max(30rem,100svh-13rem)))_minmax(0,1fr)] lg:gap-8" data-fleet-placer @keydown="onKey">
        <div class="min-w-0 max-lg:order-2">
            <div class="mb-3">
                <h2 class="text-base! font-semibold text-highlighted">{{ $t('battleship.place_title') }}</h2>
                <p class="mt-1 min-h-6 text-sm" :class="fleet.problem.value ? 'font-semibold text-error' : 'text-muted'" role="status">{{ hint }}</p>
            </div>

            <div class="relative">
                <sea-frame>
                    <task-watermark v-if="taskIcons.length" :size="size" :icons="taskIcons" />
                    <div ref="sea" class="absolute inset-0">
                        <div class="absolute inset-0 grid" :style="{ gridTemplateColumns: `repeat(${size}, minmax(0, 1fr))` }">
                            <span
                                v-for="position in size * size"
                                :key="position"
                                class="aspect-square p-0.5 text-[11px] font-semibold leading-tight text-[#cfe6ef]/80 shadow-[inset_0_0_0_1px_#0f3546] sm:px-1 sm:text-xs"
                                :data-place="coordinate(position - 1, size)"
                                @click="onSquare(position - 1)"
                            >{{ coordinate(position - 1, size) }}</span>
                        </div>
                        <u-tooltip v-for="ship in placed" :key="ship.name" :text="lockedText" :disabled="!locked" :delay-duration="100">
                            <component
                                :is="editable ? 'button' : 'div'"
                                :type="editable ? 'button' : undefined"
                                class="absolute outline-offset-[-1px] focus-visible:outline-3 focus-visible:outline-white"
                                :class="[
                                    editable ? 'cursor-grab touch-none' : '',
                                    fleet.picked.value === ship.name ? 'z-10 outline-3 outline-primary!' : '',
                                    drag?.name === ship.name ? 'opacity-30' : '',
                                ]"
                                :style="boxOf(ship, size)"
                                :aria-label="`${shipName(ship.name)}, ${$t('battleship.ship_at', { coordinate: coordinate(ship.position, size) })}`"
                                :aria-pressed="editable ? fleet.picked.value === ship.name : undefined"
                                :data-ship="ship.name"
                                @pointerdown="grab($event, ship)"
                                @pointerenter="onHover($event, ship.name)"
                                @pointerleave="leaveSoon"
                                @focus="onFocus($event, ship.name)"
                                @click="onShipClick($event, ship.name)"
                            >
                                <pixel-art :ship="ship" class="size-full" />
                            </component>
                        </u-tooltip>
                        <span
                            v-if="drag?.target"
                            class="pointer-events-none absolute z-20"
                            :class="drag.issue ? 'bg-error/40 shadow-[inset_0_0_0_3px_#ffb0a5]' : 'bg-success/40 shadow-[inset_0_0_0_3px_#a6f0ab]'"
                            :style="boxOf({ ...drag.ship, position: drag.target[0] + drag.target[1] * size }, size)"
                        />
                    </div>
                </sea-frame>

                <!-- Beside the ship from `sm` up; on a phone there is no room for that, so it has its own row under the sea. -->
                <div
                    v-if="editable"
                    class="flex rounded-lg bg-default p-0.5 text-default ring ring-default sm:shadow-lg max-sm:mt-2 max-sm:min-h-12 max-sm:items-center max-sm:justify-around sm:absolute sm:z-30"
                    :class="toolShip ? '' : 'sm:hidden'"
                    :style="toolStyle"
                    role="toolbar"
                    :aria-label="toolShip ? shipName(toolShip.name) : $t('battleship.harbour')"
                    @pointerenter="stay"
                    @pointerleave="leaveSoon"
                >
                    <template v-if="toolShip">
                        <button
                            v-for="tool in tools"
                            :key="tool.key"
                            type="button"
                            class="grid size-11 place-items-center rounded-sm hover:bg-elevated focus-visible:outline-2 focus-visible:outline-primary"
                            :class="tool.blocked ? 'text-dimmed opacity-60' : ''"
                            :aria-disabled="tool.blocked"
                            :aria-label="$t(`battleship.${tool.key}`)"
                            :title="$t(`battleship.${tool.key}`)"
                            @click="tool.run(toolShip.name)"
                        >
                            <u-icon :name="tool.icon" class="size-5" />
                        </button>
                    </template>
                    <span v-else class="px-2 text-sm text-muted">{{ $t('battleship.tools_hint') }}</span>
                </div>
            </div>
            <p class="mt-2 text-sm text-muted">{{ $t(taskIcons.length ? 'battleship.place_shuffled' : 'battleship.starts_when') }}</p>
        </div>

        <div class="flex flex-col gap-4 max-lg:contents">
            <div class="max-lg:order-1">
                <div class="mb-2 flex items-baseline justify-between gap-3">
                    <h3 class="text-base! font-semibold text-highlighted">{{ $t('battleship.harbour') }}</h3>
                    <span class="text-sm text-muted tabular-nums">{{ $t('battleship.placed_count', { count: placed.length, total: fleet.ships.value.length }) }}</span>
                </div>
                <ul class="grid grid-cols-2 gap-2 lg:grid-cols-1">
                    <li v-for="ship in fleet.ships.value" :key="ship.name">
                        <button
                            type="button"
                            class="flex min-h-14 w-full items-center gap-3 rounded-lg px-3 py-2 ring text-left transition-colors max-sm:flex-col max-sm:items-start max-sm:gap-1.5"
                            :class="[
                                fleet.picked.value === ship.name ? 'ring-2 ring-primary bg-primary/5' : showMissing && !isPlaced(ship) ? 'ring-error bg-default' : 'ring-default bg-default',
                                editable ? 'cursor-grab touch-none hover:bg-elevated' : 'cursor-default',
                            ]"
                            :aria-pressed="editable ? fleet.picked.value === ship.name : undefined"
                            :disabled="!editable"
                            :data-harbour="ship.name"
                            @pointerdown="grab($event, ship, true)"
                            @click="onHarbourClick($event, ship)"
                        >
                            <span class="flex w-26 shrink-0 items-center max-sm:w-auto">
                                <pixel-art :ship="{ name: ship.name, length: ship.length }" class="h-4 w-auto lg:h-6" />
                            </span>
                            <span class="flex w-full min-w-0 items-center gap-2">
                                <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ shipName(ship.name) }}</span>
                                <span class="inline-flex shrink-0 items-center gap-1 text-xs tabular-nums" :class="isPlaced(ship) ? 'text-success' : 'text-muted'">
                                    <u-icon v-if="isPlaced(ship)" name="i-lucide-check" class="size-3.5" />{{ isPlaced(ship)
                                        ? coordinate(ship.position, size)
                                        : $t('battleship.ship_length', { count: ship.length }) }}
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
            </div>

            <div v-if="isCaptain" class="max-lg:order-3">
                <template v-if="locked">
                    <u-button color="neutral" variant="outline" icon="i-lucide-lock-open" :label="$t('battleship.unlock')" :loading="saving" @click="save(false)" />
                </template>
                <template v-else>
                    <div class="grid grid-cols-3 gap-2">
                        <u-button class="justify-center max-sm:gap-1 max-sm:px-1" color="neutral" variant="outline" icon="i-lucide-dices" :label="$t('battleship.random')" @click="fleet.shuffle()" />
                        <u-button class="justify-center max-sm:gap-1 max-sm:px-1" color="neutral" variant="outline" icon="i-lucide-undo-2" :label="$t('battleship.undo')" :disabled="!fleet.history.value.length" @click="fleet.undo()" />
                        <u-button class="justify-center max-sm:gap-1 max-sm:px-1" color="neutral" variant="outline" icon="i-lucide-eraser" :label="$t('battleship.clear')" :disabled="!placed.length" @click="fleet.clear()" />
                    </div>
                    <u-button class="mt-2 w-full justify-center" size="lg" icon="i-lucide-lock" :label="$t('battleship.lock')" :loading="saving" @click="lock" />
                    <p v-if="lockProblem" class="mt-2 text-sm font-semibold text-error" role="alert">{{ lockProblem }}</p>
                    <p class="mt-2 text-sm text-muted">
                        <span v-if="isSaved && !saving" class="mr-2 inline-flex items-center gap-1 text-success"><u-icon name="i-lucide-check" class="size-4" />{{ $t('battleship.fleet_saved') }}</span>
                        <template v-if="!isSaved">{{ $t('battleship.place_auto') }}</template>
                    </p>
                </template>
            </div>

            <dl v-if="editable" class="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 pt-2 text-sm text-muted max-lg:hidden">
                <template v-for="key in KEYS" :key="key.does">
                    <dt class="flex gap-1"><u-kbd v-for="value in key.keys" :key="value" :value="value" /></dt>
                    <dd>{{ $t(`battleship.${key.does}`) }}</dd>
                </template>
            </dl>
        </div>

        <pixel-art
            v-if="drag?.moving"
            :ship="drag.ship"
            class="pointer-events-none fixed z-50 drop-shadow-[0_6px_0_rgb(0_0_0/0.4)]"
            :style="ghostStyle"
        />
    </section>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import PixelArt from '@/Components/Battleship/PixelArt.vue';
import SeaFrame from '@/Components/Battleship/SeaFrame.vue';
import TaskWatermark from '@/Components/Battleship/TaskWatermark.vue';
import { shipName, useFleet } from '@/Composables/useFleet';
import { boxOf, cellsOf, clampToSea, coordinate, isPlaced, placementProblem, spanOf } from '@/Support/battleship';
import { formatShort, toMoment } from '@/Support/eventTime';

const props = defineProps({
    eventId: { type: String, required: true },
    size: { type: Number, required: true },
    // `[{ name, length, position, vertical }]`, as it is saved.
    saved: { type: Array, required: true },
    // What is in play, not where: see BattleshipService::taskIcons().
    taskIcons: { type: Array, default: () => [] },
    locked: { type: Boolean, default: false },
    startsAt: { type: String, default: null },
    isCaptain: { type: Boolean, default: false },
});

const editable = computed(() => props.isCaptain && !props.locked);
const lockedText = computed(() => trans(props.isCaptain ? 'battleship.ship_locked' : 'battleship.ship_locked_member'));

const saving = ref(false);
const isSaved = ref(false);
const saveProblem = ref('');
const showMissing = ref(false);
let saveTimer = null;
let dirty = false;

const fleet = useFleet({
    size: () => props.size,
    onChange: () => {
        dirty = true;
        isSaved.value = false;
        saveProblem.value = '';
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => save(false, true), 700);
    },
});

fleet.load(props.saved);
watch(() => props.saved, (ships) => {
    if (!dirty) fleet.load(ships);
});

const placed = computed(() => fleet.ships.value.filter(isPlaced));

const lockProblem = computed(() => {
    if (saveProblem.value) return saveProblem.value;
    if (!showMissing.value || !fleet.missing.value.length) return '';

    const names = fleet.missing.value.map((ship) => shipName(ship.name));
    const last = names.pop();

    return trans('battleship.missing_ships', { ships: names.length ? trans('battleship.ships_and', { a: names.join(', '), b: last }) : last });
});

function lock() {
    showMissing.value = true;
    if (!fleet.missing.value.length) save(true);
}

/** Every change is saved as a draft, so the start never catches a captain with an empty sea. */
function save(locking, quiet = false) {
    clearTimeout(saveTimer);
    dirty = false;
    if (!quiet) saving.value = true;

    router.put(`/events/${props.eventId}/battleship/fleet`, {
        lock: locking,
        ships: fleet.ships.value.map(({ name, position, vertical }) => ({ name, position, vertical })),
    }, {
        async: quiet,
        showProgress: !quiet,
        preserveScroll: true,
        preserveState: true,
        only: ['battle', 'fleet', 'joined'],
        onSuccess: () => {
            isSaved.value = !dirty;
            if (locking) fleet.pick(null);
        },
        onError: (errors) => {
            console.error(errors);
            saveProblem.value = Object.values(errors)[0];
        },
        onFinish: () => {
            if (!quiet) saving.value = false;
        },
    });
}

onBeforeUnmount(() => {
    if (dirty) save(false, true);
    stopDrag?.();
    clearTimeout(leaveTimer);
});

const startText = computed(() => {
    const moment = toMoment(props.startsAt);

    return moment ? trans('battleship.start_at', { time: formatShort(moment) }) : trans('battleship.start_open');
});

const hint = computed(() => {
    if (!props.isCaptain) return trans('battleship.place_member');
    if (props.locked) return trans('battleship.place_locked', { start: startText.value });
    if (drag.value?.issue) return fleet.explain(drag.value.ship, drag.value.issue);
    if (fleet.problem.value) return fleet.problem.value;
    if (fleet.pickedShip.value && !isPlaced(fleet.pickedShip.value)) return trans('battleship.place_picked', { ship: shipName(fleet.picked.value) });

    return trans(fleet.missing.value.length ? 'battleship.place_intro' : 'battleship.place_done', { start: startText.value });
});

function onSquare(position) {
    if (!editable.value) return;

    const ship = fleet.pickedShip.value;
    if (ship && !isPlaced(ship)) fleet.placeNear(ship.name, position % props.size, Math.floor(position / props.size));
    else fleet.pick(null);
}

// ------------------------------------------------------------- toolbar

const hovered = ref(null);
let leaveTimer = null;

function onHover(event, name) {
    if (event.pointerType !== 'mouse' || !editable.value) return;
    stay();
    hovered.value = name;
}

function onFocus(event, name) {
    if (editable.value && event.target.matches(':focus-visible')) fleet.pick(name);
}

function stay() {
    clearTimeout(leaveTimer);
}

function leaveSoon() {
    clearTimeout(leaveTimer);
    leaveTimer = setTimeout(() => (hovered.value = null), 250);
}

const toolShip = computed(() => {
    if (!editable.value || drag.value?.moving) return null;

    return placed.value.find((ship) => ship.name === (fleet.picked.value ?? hovered.value)) ?? null;
});

const TOOLS = [
    { key: 'rotate', icon: 'i-lucide-rotate-cw', run: (name) => fleet.turn(name) },
    { key: 'move_left', icon: 'i-lucide-arrow-left', by: [-1, 0] },
    { key: 'move_right', icon: 'i-lucide-arrow-right', by: [1, 0] },
    { key: 'move_up', icon: 'i-lucide-arrow-up', by: [0, -1] },
    { key: 'move_down', icon: 'i-lucide-arrow-down', by: [0, 1] },
    { key: 'take_off', icon: 'i-lucide-anchor', run: (name) => takeOff(name) },
];

const tools = computed(() => TOOLS.map((tool) => ({
    ...tool,
    run: tool.run ?? ((name) => fleet.move(name, ...tool.by)),
    blocked: Boolean(tool.by) && !fleet.canMove(toolShip.value, ...tool.by),
})));

function takeOff(name) {
    hovered.value = null;
    fleet.takeOff(name);
}

// Six buttons of 44px in their frame.
const TOOL_WIDTH = 272;
const TOOL_HEIGHT = 52;

/** Above or under the ship, whichever hides the least of the rest of the fleet. */
const toolStyle = computed(() => {
    const ship = toolShip.value;
    const width = sea.value?.clientWidth ?? 0;
    if (!ship || !width || width < TOOL_WIDTH * 1.5) return undefined;

    const cell = width / props.size;
    const span = spanOf(ship);
    const x = ship.position % props.size;
    const y = Math.floor(ship.position / props.size);
    const left = Math.max(0, Math.min(width - TOOL_WIDTH, (x + span.width / 2) * cell - TOOL_WIDTH / 2));
    const others = placed.value.filter((s) => s.name !== ship.name).flatMap((s) => cellsOf(s, props.size));
    const hides = (top) => others.filter((position) => {
        const cx = (position % props.size) * cell;
        const cy = Math.floor(position / props.size) * cell;

        return cx < left + TOOL_WIDTH && cx + cell > left && cy < top + TOOL_HEIGHT && cy + cell > top;
    }).length;

    const [top] = [y * cell - TOOL_HEIGHT - 2, (y + span.height) * cell + 2]
        .filter((option) => option >= 0 && option + TOOL_HEIGHT <= width)
        .sort((a, b) => hides(a) - hides(b));

    return { left: `${left + 3}px`, top: `${(top ?? 0) + 3}px` };
});

// ------------------------------------------------------------ dragging

const sea = ref(null);
const drag = ref(null);
let stopDrag = null;
let justDragged = false;

const ghostStyle = computed(() => {
    const { cell, offset, x, y, ship } = drag.value;
    const { width, height } = spanOf(ship);

    return {
        width: `${width * cell}px`,
        height: `${height * cell}px`,
        left: `${x - (offset[0] + 0.5) * cell}px`,
        top: `${y - (offset[1] + 0.5) * cell}px`,
    };
});

function grab(event, ship, fromHarbour = false) {
    if (event.button || !editable.value) return;

    const box = sea.value.getBoundingClientRect();
    const cell = box.width / props.size;
    const start = [event.clientX, event.clientY];
    // Which square of the ship is held: it keeps that square under the pointer.
    const offset = fromHarbour || !isPlaced(ship)
        ? (ship.vertical ? [0, (ship.length - 1) / 2] : [(ship.length - 1) / 2, 0])
        : [
            Math.floor((event.clientX - box.left) / cell) - (ship.position % props.size),
            Math.floor((event.clientY - box.top) / cell) - Math.floor(ship.position / props.size),
        ];
    justDragged = false;

    const move = (e) => {
        if (!drag.value) {
            if (Math.hypot(e.clientX - start[0], e.clientY - start[1]) < 6) return;
            fleet.pick(ship.name);
        }

        e.preventDefault();
        const now = sea.value.getBoundingClientRect();
        const x = (e.clientX - now.left) / cell;
        const y = (e.clientY - now.top) / cell;
        const outside = x < -0.5 || y < -0.5 || x > props.size + 0.5 || y > props.size + 0.5;
        const target = outside ? null : clampToSea(ship, Math.round(x - offset[0] - 0.5), Math.round(y - offset[1] - 0.5), props.size);

        drag.value = {
            name: ship.name,
            ship,
            cell,
            offset,
            moving: true,
            x: e.clientX,
            y: e.clientY,
            target,
            issue: target ? placementProblem(fleet.ships.value, ship, ...target, props.size) : null,
        };
    };

    const drop = () => {
        const { target } = drag.value ?? {};
        justDragged = Boolean(drag.value);
        stopDrag();
        if (target && target[0] + target[1] * props.size !== ship.position) fleet.place(ship.name, ...target);
    };

    const cancel = (e) => {
        if (e.type === 'keydown' && e.key !== 'Escape') return;
        stopDrag();
    };

    stopDrag = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', drop);
        window.removeEventListener('pointercancel', cancel);
        window.removeEventListener('keydown', cancel);
        drag.value = null;
        stopDrag = null;
    };

    window.addEventListener('pointermove', move, { passive: false });
    window.addEventListener('pointerup', drop);
    window.addEventListener('pointercancel', cancel);
    window.addEventListener('keydown', cancel);
}

/** The click a browser sends after a drag is not a tap. */
function wasDrag() {
    const was = justDragged;
    justDragged = false;

    return was;
}

function onShipClick(event, name) {
    if (!editable.value || wasDrag()) return;

    const ship = fleet.pickedShip.value;

    // A ship from the harbour, dropped onto one that is already there.
    if (ship && !isPlaced(ship) && event.detail > 0) {
        const box = sea.value.getBoundingClientRect();
        const cell = box.width / props.size;
        fleet.placeNear(ship.name, Math.floor((event.clientX - box.left) / cell), Math.floor((event.clientY - box.top) / cell));

        return;
    }

    fleet.pick(name);
}

function onHarbourClick(event, ship) {
    if (wasDrag()) return;

    // Without a pointer there is no square to tap: put it on the first free spot and move it from there.
    if (event.detail === 0 && !isPlaced(ship)) {
        for (let position = 0; position < props.size * props.size; position++) {
            const at = [position % props.size, Math.floor(position / props.size)];
            if (!placementProblem(fleet.ships.value, ship, ...at, props.size)) {
                fleet.place(ship.name, ...at);

                return;
            }
        }
    }

    fleet.pick(fleet.picked.value === ship.name ? null : ship.name);
}

const KEYS = [
    { does: 'key_turn', keys: ['R'] },
    { does: 'key_move', keys: ['arrowleft', 'arrowup', 'arrowdown', 'arrowright'] },
    { does: 'key_take_off', keys: ['delete'] },
];

const ARROWS = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };

function onKey(event) {
    const ship = fleet.pickedShip.value;
    if (!editable.value || !ship || event.ctrlKey || event.metaKey || event.altKey) return;

    if (event.key === 'Escape') fleet.pick(null);
    else if (event.key.toLowerCase() === 'r') fleet.turn(ship.name);
    else if (ARROWS[event.key] && isPlaced(ship)) fleet.move(ship.name, ...ARROWS[event.key]);
    else if (['Delete', 'Backspace'].includes(event.key) && isPlaced(ship)) takeOff(ship.name);
    else return;

    event.preventDefault();
}
</script>
