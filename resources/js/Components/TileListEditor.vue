<template>
    <u-modal
        v-model:open="isOpen"
        :title="$t(isBattle ? 'battleship.tasks_title' : locked ? 'tile_list.open_full' : 'tile_list.title')"
        :description="$t(locked ? 'events.tiles_locked' : isBattle ? 'battleship.tasks_desc' : isBingo ? 'tile_list.desc_bingo' : 'tile_list.desc_board')"
        :ui="{ content: 'max-w-2xl' }"
    >
        <template #body>
            <div class="space-y-4">
                <!-- How far along you are. A grid of 49 tiles gives no answer
                     to "am I done", and counting empty squares by eye is the
                     job this list exists to replace. -->
                <div v-if="!isBingo || filled > 0">
                    <div class="flex items-center justify-between text-sm mb-1.5">
                        <span class="text-muted">{{ $t('tile_list.progress', { filled, total: rows.length }) }}</span>
                        <span class="tabular-nums text-highlighted">{{ pct }}%</span>
                    </div>
                    <u-progress :model-value="pct" size="sm" />
                </div>

                <!-- The way out of filling 49 rows by hand, offered up front
                     while there is anything left to fill. -->
                <div
                    v-if="!locked && !isBingo && filled < rows.length"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 rounded-lg ring ring-default p-3"
                >
                    <p class="text-sm text-muted flex-1">{{ $t('tile_list.fill_rest_hint') }}</p>
                    <u-button
                        color="primary"
                        icon="i-lucide-wand-sparkles"
                        class="shrink-0 justify-center"
                        :loading="fillingRest"
                        :label="$t('tile_list.fill_rest')"
                        @click="fillRest"
                    />
                </div>

                <div v-if="!locked && isBingo && filled === 0" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <button
                        type="button"
                        class="flex flex-col items-start gap-1.5 rounded-lg p-4 text-left ring ring-primary/60 bg-primary/5 hover:bg-primary/10 transition-colors disabled:opacity-60"
                        :disabled="rolling"
                        @click="roll()"
                    >
                        <span class="flex items-center gap-2 font-semibold text-highlighted">
                            <u-icon :name="rolling ? 'i-lucide-loader-circle' : 'i-lucide-dices'" class="size-5 text-primary" :class="rolling ? 'animate-spin' : ''" />
                            {{ $t(isBattle ? 'battleship.fill_random' : 'tile_list.start_random_title') }}
                        </span>
                        <span class="text-sm text-muted">{{ $t('tile_list.start_random_desc') }}</span>
                    </button>
                    <button
                        type="button"
                        class="flex flex-col items-start gap-1.5 rounded-lg p-4 text-left ring ring-default hover:bg-elevated transition-colors"
                        @click="toggle(0)"
                    >
                        <span class="flex items-center gap-2 font-semibold text-highlighted">
                            <u-icon name="i-lucide-pencil" class="size-5 text-muted" />
                            {{ $t('tile_list.start_manual_title') }}
                        </span>
                        <span class="text-sm text-muted">{{ $t('tile_list.start_manual_desc') }}</span>
                    </button>
                </div>

                <div
                    v-else-if="!locked && isBingo && filled < rows.length"
                    class="flex flex-col sm:flex-row sm:items-center gap-3 rounded-lg ring ring-primary/60 bg-primary/5 p-3"
                >
                    <p class="text-sm text-muted flex-1">{{ $t('tile_list.fill_empty_hint', { count: rows.length - filled }) }}</p>
                    <u-button
                        color="primary"
                        icon="i-lucide-dices"
                        class="shrink-0 justify-center"
                        :loading="rolling"
                        :label="$t('tile_list.fill_empty')"
                        @click="roll()"
                    />
                </div>

                <u-alert
                    v-else-if="!locked && isBingo && (justRolled || reviewing)"
                    color="success"
                    variant="subtle"
                    icon="i-lucide-dices"
                    :title="$t('tile_list.review_title')"
                    :description="$t('tile_list.review_desc')"
                />

                <!-- Which way the numbering runs. The two grids genuinely
                     disagree — a Snakes & Ladders board is a track that
                     starts bottom-left and snakes upward, a bingo card is
                     read like text — and a numbered list with no stated
                     direction is a list you cannot map onto the board. -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p v-if="!isBattle" class="flex items-start gap-2 text-xs text-muted">
                        <u-icon :name="isBingo ? 'i-lucide-corner-down-right' : 'i-lucide-move-up-right'" class="size-4 shrink-0" />
                        {{ $t(isBingo ? 'tile_list.direction_bingo' : 'tile_list.direction_board') }}
                    </p>
                    <u-switch v-if="filled > 0" v-model="onlyEmpty" class="shrink-0" :label="$t('tile_list.only_empty')" />
                </div>

                <div class="divide-y divide-default rounded-lg ring ring-default max-h-[26rem] overflow-y-auto">
                    <div v-for="row in visibleRows" :key="row.position">
                        <div class="flex items-center" :class="expanded === row.position ? 'bg-elevated' : ''">
                            <button
                                type="button"
                                class="flex-1 min-w-0 flex items-center gap-3 px-3 py-2.5 text-left transition-colors"
                                :class="locked ? 'cursor-default' : 'hover:bg-elevated'"
                                :disabled="locked"
                                @click="toggle(row.position)"
                            >
                                <span class="w-8 shrink-0 text-xs font-semibold tabular-nums text-muted">
                                    {{ row.label }}
                                </span>

                                <img v-if="row.iconUrl" :src="row.iconUrl" alt="" class="size-6 object-contain shrink-0" />
                                <u-icon v-else-if="row.isWildcard" name="i-lucide-star" class="size-5 text-warning shrink-0" />
                                <!-- A snake or a ladder is not an unfilled tile
                                     waiting for a task, so it does not get the
                                     dashed square and the word "Empty" — the
                                     badge to the right says what it is instead. -->
                                <u-icon
                                    v-else-if="row.type === 'SNAKE'"
                                    name="i-lucide-move-down"
                                    class="size-5 text-error shrink-0"
                                />
                                <u-icon
                                    v-else-if="row.type === 'LADDER'"
                                    name="i-lucide-move-up"
                                    class="size-5 text-success shrink-0"
                                />
                                <u-icon v-else-if="row.type === 'REROLL'" name="i-lucide-dices" class="size-5 text-info shrink-0" />
                                <u-icon v-else-if="row.end" name="i-lucide-flag" class="size-5 text-primary shrink-0" />
                                <u-icon v-else name="i-lucide-square-dashed" class="size-5 text-dimmed shrink-0" />

                                <span class="flex-1 min-w-0 truncate text-sm" :class="rowLabel(row).muted ? 'text-dimmed italic' : ''">
                                    {{ rowLabel(row).text }}
                                </span>

                                <!-- Snakes and ladders say where they go, since
                                     that is the whole of what makes them one. -->
                                <u-badge
                                    v-if="isDirty(row.position)"
                                    :label="$t('tile_list.unsaved')"
                                    color="warning"
                                    variant="subtle"
                                    size="sm"
                                    class="shrink-0"
                                />

                                <u-badge
                                    v-if="isJumpType(row.type)"
                                    :label="row.type === 'SNAKE'
                                        ? $t('tile_list.snake_to', { n: (row.targetPosition ?? 0) + 1 })
                                        : $t('tile_list.ladder_to', { n: (row.targetPosition ?? 0) + 1 })"
                                    :color="row.type === 'SNAKE' ? 'error' : 'success'"
                                    variant="subtle"
                                    size="sm"
                                    class="shrink-0"
                                />

                                <u-icon
                                    v-if="!locked"
                                    :name="expanded === row.position ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                                    class="size-4 text-muted shrink-0"
                                />
                            </button>
                            <u-button
                                v-if="!locked && isBingo && !row.isWildcard"
                                color="neutral"
                                variant="ghost"
                                icon="i-lucide-dices"
                                class="shrink-0 self-stretch px-3 rounded-none"
                                :loading="rollingPosition === row.position"
                                :disabled="rolling || isDirty(row.position)"
                                :aria-label="$t('tile_list.reroll', { n: row.label })"
                                :title="$t('tile_list.reroll', { n: row.label })"
                                @click="roll([row.position])"
                            />
                        </div>

                        <!-- Inline rather than a nested dialog. A modal on top
                             of a modal traps focus twice and hides the list
                             you are working down, which is the only reason to
                             be in a list. -->
                        <div v-if="!locked && expanded === row.position" class="px-3 pb-3 pt-1 space-y-3 bg-elevated/50">
                            <!-- Gone rather than disabled on a snake or a
                                 ladder — see TileEditModal for the same call.
                                 Nobody ever stands on one, so a task on it is
                                 a task that cannot be done. -->
                            <template v-if="!draftHasTask">
                                <p class="text-xs text-muted">{{ $t(isJumpType(draft.type) ? 'tile_editor.jump_has_no_task' : 'tile_editor.reroll_has_no_task') }}</p>
                            </template>
                            <template v-else>
                                <p v-if="row.end" class="text-xs text-muted">{{ $t(`tile_editor.${row.end}_hint`) }}</p>

                                <u-form-field :label="$t('tile_editor.task')">
                                    <task-picker
                                        :model-value="draft.task"
                                        :event-id="eventId"
                                        @update:model-value="(task) => (draft.task = task)"
                                    />
                                </u-form-field>

                                <u-form-field :label="$t('tile_editor.title_override')">
                                    <u-input v-model="draft.titleOverride" class="w-full" :placeholder="draft.task?.title ?? ''" />
                                </u-form-field>

                                <gather-choice v-if="draftCounting.asksGathered" v-model="draft.gathered" />

                                <!-- "Only counts from N." Carried here as
                                     well as in the two modals: this list is
                                     the other way to set what a square or a
                                     tile asks for, and a field it does not
                                     send is a field it silently resets. -->
                                <u-form-field
                                    :label="$t(draftCounting.countKey)"
                                    :description="$t(`${draftCounting.countKey}_desc`)"
                                >
                                    <u-input v-model.number="draft.requiredCount" type="number" min="1" max="1000" class="w-full sm:max-w-32" />
                                </u-form-field>

                                <u-form-field
                                    v-if="draftCounting.asksMinimum"
                                    :label="$t('tile_editor.min_quantity')"
                                    :description="$t('tile_editor.min_quantity_desc')"
                                >
                                    <u-input v-model.number="draft.minQuantity" type="number" min="1" class="w-full sm:max-w-32" />
                                </u-form-field>
                            </template>

                            <template v-if="isBingo && !isBattle">
                                <u-form-field :description="$t('bingo.wildcard_desc')">
                                    <u-switch v-model="draft.isWildcard" :label="$t('bingo.wildcard_field')" />
                                </u-form-field>

                                <u-form-field :label="$t('bingo.points_field')">
                                    <u-input v-model.number="draft.points" type="number" min="0" max="1000" class="w-full sm:max-w-32" />
                                </u-form-field>
                            </template>

                            <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <u-form-field :label="$t('tile_editor.tile_type')">
                                    <u-select v-model="draft.type" :items="tileTypeOptions(row.position)" class="w-full" />
                                </u-form-field>

                                <!-- A picker, not a number box. "Target
                                     position" asked people to know the
                                     board's own zero-based indexing; this
                                     lists the tiles by the number printed on
                                     them. -->
                                <u-form-field v-if="isJumpType(draft.type)" :label="$t('tile_editor.target_tile')" :error="saveErrors.target_position">
                                    <u-select v-model="draft.targetPosition" :items="targetOptions(row.position)" class="w-full" />
                                </u-form-field>
                            </div>

                            <div class="flex items-center gap-2">
                                <u-button
                                    color="primary"
                                    size="sm"
                                    :loading="saving"
                                    :label="$t('common.save')"
                                    @click="save(row)"
                                />
                                <u-button
                                    color="neutral"
                                    variant="ghost"
                                    size="sm"
                                    :label="$t('common.cancel')"
                                    @click="discard(row.position)"
                                />
                                <u-button
                                    v-if="!isBingo && row.exists"
                                    color="error"
                                    variant="ghost"
                                    size="sm"
                                    icon="i-lucide-trash-2"
                                    class="ms-auto"
                                    :label="$t('tile_editor.clear_tile')"
                                    @click="clear(row)"
                                />
                            </div>
                        </div>
                    </div>

                    <p v-if="!visibleRows.length" class="px-3 py-8 text-center text-sm text-muted">
                        {{ $t('tile_list.all_filled') }}
                    </p>
                </div>
            </div>
        </template>

        <template #footer>
            <p v-if="dirtyCount" class="text-xs text-warning w-full sm:w-auto">
                {{ $t('tile_list.unsaved_count', { count: dirtyCount }) }}
            </p>
            <u-button color="neutral" variant="outline" class="ms-auto" :label="$t('tile_list.done')" @click="isOpen = false" />
        </template>
    </u-modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import GatherChoice from '@/Components/GatherChoice.vue';
import TaskPicker from '@/Components/TaskPicker.vue';
import { canHoldJump, isJumpType, openEnd, jumpTargetPositions } from '@/Support/board';
import { countingFor } from '@/Support/taskKind';

/**
 * Fills in a whole board, one row at a time.
 *
 * The grid is the right shape for playing a board and the wrong one for
 * building it: clicking 49 tiles in turn with no sense of how many are still
 * empty is the part of setting up an event that actually takes an hour. This
 * is the same data as a list — numbered, countable, filterable down to what
 * is still blank.
 *
 * One component for both grids because the differences are two: which way
 * the numbering runs, and what a row carries besides a task (a bingo square
 * has points and a free-square flag; a Snakes & Ladders tile has a type and
 * somewhere to send you).
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    eventId: { type: String, required: true },
    // 'BINGO', 'SNAKES_LADDERS' or 'BATTLESHIP'.
    type: { type: String, required: true },
    // Bingo: the card's squares. Snakes & Ladders: the tiles that exist so
    // far — the rest of the grid is filled in from `total`, since an S&L
    // tile is only created on first edit.
    items: { type: Array, default: () => [] },
    total: { type: Number, required: true },
    // Opened straight after a random fill from the board, to review it.
    reviewing: { type: Boolean, default: false },
    // The event is over: the list can be read, not changed.
    locked: { type: Boolean, default: false },
});

const emit = defineEmits(['update:open']);

const isOpen = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const isBattle = computed(() => props.type === 'BATTLESHIP');
// A sea is a card without points or free squares.
const isBingo = computed(() => props.type === 'BINGO' || isBattle.value);
const gridPath = computed(() => `/events/${props.eventId}/${isBattle.value ? 'battleship' : 'bingo'}`);

const rolling = ref(false);
const rollingPosition = ref(null);
const justRolled = ref(false);

/** Random tasks: every empty square, or a new roll for the given positions. */
function roll(positions = null) {
    rolling.value = true;
    rollingPosition.value = positions?.length === 1 ? positions[0] : null;

    router.post(`${gridPath.value}/fill`, positions ? { positions } : {}, {
        preserveScroll: true,
        onSuccess: () => {
            if (!positions) justRolled.value = true;
            positions?.forEach((position) => {
                // The open row renders from its draft, so it gets the new roll rather than none.
                if (expanded.value === position) drafts.value[position] = draftFrom(rows.value[position]);
                else delete drafts.value[position];
            });
        },
        onError: (errors) => console.error(errors),
        onFinish: () => {
            rolling.value = false;
            rollingPosition.value = null;
        },
    });
}

const fillingRest = ref(false);

function fillRest() {
    fillingRest.value = true;
    router.post(`/events/${props.eventId}/tiles/fill`, {}, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => (fillingRest.value = false),
    });
}

/**
 * One row per position, whether or not a record exists for it yet.
 *
 * `label` is the number printed on the tile — position + 1 — because that is
 * what the board shows and what somebody reading this list will look for.
 */
const rows = computed(() => Array.from({ length: props.total }, (_, position) => {
    const item = props.items.find((i) => i.position === position) ?? null;

    return {
        position,
        label: String(position + 1),
        exists: item !== null,
        id: item?.id ?? null,
        title: item?.label ?? item?.title_override ?? item?.task?.title ?? null,
        iconUrl: item?.iconUrl ?? item?.task?.icon_url ?? null,
        task: item?.task ?? null,
        titleOverride: item?.titleOverride ?? item?.title_override ?? '',
        points: item?.points ?? 1,
        // camelCase from the bingo payload, snake_case from a raw Tile row —
        // this list is fed by both.
        minQuantity: item?.minQuantity ?? item?.min_quantity ?? 1,
        gathered: item?.gathered ?? false,
        requiredCount: item?.requiredCount ?? item?.required_count ?? 1,
        isWildcard: item?.isWildcard ?? false,
        type: item?.type ?? 'NORMAL',
        targetPosition: item?.target_position ?? null,
        end: isBingo.value ? null : openEnd(item ?? { position }, props.total),
    };
}));

const draftHasTask = computed(() => isBingo.value || draft.value?.type === 'NORMAL');

/**
 * What the row says about itself when it has no task title.
 *
 * A snake tile has no task by design, so "Empty" would be reporting a gap
 * that nobody is meant to fill — and the progress count below would keep
 * telling a host they were short of a full board they had already finished.
 */
function rowLabel(row) {
    if (row.title) return { text: row.title, muted: false };

    if (row.isWildcard) return { text: trans('bingo.wildcard'), muted: false };

    if (row.type === 'SNAKE') return { text: trans('tile_editor.type_snake_full'), muted: false };

    if (row.type === 'LADDER') return { text: trans('tile_editor.type_ladder_full'), muted: false };

    if (row.type === 'REROLL') return { text: trans('tile_editor.type_reroll'), muted: false };

    if (row.end) return { text: trans(`board.${row.end}`), muted: false };

    return { text: trans('tile_list.empty'), muted: true };
}

// A square counts as filled once it asks for something — a task, a wording
// of its own, or the free-square flag. A snake or a ladder counts too: it is
// finished the moment it has a type, and counting it as a hole would put a
// fully built board at 90%. So does an open Start or Finish.
const isFilled = (row) => Boolean(row.title || row.isWildcard || row.type !== 'NORMAL' || row.end);
const filled = computed(() => rows.value.filter(isFilled).length);
const pct = computed(() => (rows.value.length ? Math.round((filled.value / rows.value.length) * 100) : 0));

const onlyEmpty = ref(false);

const visibleRows = computed(() => (
    onlyEmpty.value
        ? rows.value.filter((r) => !isFilled(r))
        : rows.value
));

const expanded = ref(null);
const saving = ref(false);

// Unsaved edits per row, kept until saved or cancelled.
const drafts = ref({});

const draft = computed(() => (expanded.value === null ? null : drafts.value[expanded.value] ?? null));

const draftCounting = computed(() => countingFor(draft.value?.task, draft.value?.gathered));

function draftFrom(row) {
    return {
        task: row.task,
        titleOverride: row.titleOverride ?? '',
        points: row.points ?? 1,
        minQuantity: row.minQuantity ?? 1,
        gathered: row.gathered ?? false,
        requiredCount: row.requiredCount ?? 1,
        isWildcard: row.isWildcard ?? false,
        type: row.type ?? 'NORMAL',
        targetPosition: row.targetPosition,
    };
}

function isDirty(position) {
    const pending = drafts.value[position];
    const row = rows.value[position];

    if (!pending || !row) return false;

    const saved = draftFrom(row);

    return (pending.task?.id ?? null) !== (saved.task?.id ?? null)
        || (pending.titleOverride || '') !== (saved.titleOverride || '')
        || Number(pending.points) !== Number(saved.points)
        || Number(pending.minQuantity) !== Number(saved.minQuantity)
        || Number(pending.requiredCount) !== Number(saved.requiredCount)
        || pending.gathered !== saved.gathered
        || pending.isWildcard !== saved.isWildcard
        || pending.type !== saved.type
        || (pending.targetPosition ?? null) !== (saved.targetPosition ?? null);
}

const dirtyCount = computed(() => Object.keys(drafts.value).filter((position) => isDirty(Number(position))).length);

function toggle(position) {
    if (expanded.value === position) {
        if (!isDirty(position)) delete drafts.value[position];
        expanded.value = null;

        return;
    }

    if (expanded.value !== null && !isDirty(expanded.value)) delete drafts.value[expanded.value];

    if (!drafts.value[position]) {
        drafts.value[position] = draftFrom(rows.value.find((r) => r.position === position));
    }

    expanded.value = position;
}

function discard(position) {
    delete drafts.value[position];
    expanded.value = null;
}

watch(() => props.open, (open) => {
    if (!open) {
        expanded.value = null;
        justRolled.value = false;
    }
});

function tileTypeOptions(position) {
    const normal = { label: trans('tile_editor.type_normal'), value: 'NORMAL' };

    if (!canHoldJump(position, props.total)) return [normal];

    return [
        normal,
        { label: trans('tile_editor.type_snake_full'), value: 'SNAKE' },
        { label: trans('tile_editor.type_ladder_full'), value: 'LADDER' },
        { label: trans('tile_editor.type_reroll_full'), value: 'REROLL' },
    ];
}

/** The tiles this jump may lead to, by printed number — not zero-based position. */
function targetOptions(from) {
    return jumpTargetPositions(draft.value?.type, from, props.total)
        .map((position) => ({ label: trans('tile_list.tile_n', { n: position + 1 }), value: position }));
}

// A target picked for a ladder points the wrong way once the tile becomes a
// snake, so it is dropped rather than carried over.
watch(() => draft.value?.type, () => {
    if (!draft.value || draft.value.targetPosition === null) return;

    if (!jumpTargetPositions(draft.value.type, expanded.value, props.total).includes(draft.value.targetPosition)) {
        draft.value.targetPosition = null;
    }
});

const saveErrors = ref({});

watch(expanded, () => (saveErrors.value = {}));

function save(row) {
    const d = draft.value;
    const counting = countingFor(d.task, d.gathered);

    saving.value = true;
    saveErrors.value = {};

    const done = {
        preserveScroll: true,
        onSuccess: () => discard(row.position),
        onError: (errors) => {
            console.error(errors);
            saveErrors.value = errors;
        },
        onFinish: () => (saving.value = false),
    };

    if (isBingo.value) {
        router.patch(`${gridPath.value}/squares/${row.id}`, {
            task_id: d.isWildcard ? null : (d.task?.id ?? null),
            title_override: d.titleOverride || null,
            points: d.points,
            min_quantity: d.isWildcard || !counting.asksMinimum ? 1 : (Number(d.minQuantity) || 1),
            gathered: !d.isWildcard && counting.gathered,
            required_count: d.isWildcard ? 1 : (Number(d.requiredCount) || 1),
            is_wildcard: d.isWildcard,
        }, done);

        return;
    }

    router.post(`/events/${props.eventId}/tiles`, {
        position: row.position,
        task_id: draftHasTask.value ? (d.task?.id ?? null) : null,
        title_override: draftHasTask.value ? (d.titleOverride || null) : null,
        min_quantity: !draftHasTask.value || !counting.asksMinimum ? 1 : (Number(d.minQuantity) || 1),
        gathered: draftHasTask.value && counting.gathered,
        required_count: draftHasTask.value ? (Number(d.requiredCount) || 1) : 1,
        type: d.type,
        target_position: isJumpType(d.type) ? d.targetPosition : null,
    }, done);
}

function clear(row) {
    router.delete(`/events/${props.eventId}/tiles/${row.id}`, {
        preserveScroll: true,
        onSuccess: () => discard(row.position),
        onError: (errors) => console.error(errors),
    });
}
</script>
