<template>
    <teleport to="body">
        <transition name="quick-fill-fade">
            <div
                v-if="isOpen && expanded && !placing"
                class="fixed inset-0 z-[60] bg-elevated/75"
                @click="collapse"
                @wheel.prevent
                @touchmove.prevent
            />
        </transition>

        <transition name="quick-fill-fade">
            <section
                v-if="isOpen"
                ref="panel"
                role="dialog"
                :aria-modal="expanded"
                :aria-label="heading"
                data-quick-fill
                class="fixed z-[61] flex flex-col overflow-hidden bg-default ring ring-default shadow-xl rounded-xl max-sm:rounded-b-none"
                :class="placing ? ['pointer-events-none', isPhone ? 'translate-y-full' : 'opacity-0'] : ''"
                :inert="Boolean(placing?.picking)"
                :style="{ left: `${spot.left}px`, top: `${spot.top}px`, width: `${panelWidth}px`, maxHeight: `${maxHeight}px` }"
                @keydown.tab="keepFocusInside"
            >
                <header class="flex items-center gap-2 shrink-0 pl-4 pr-1.5 py-1.5 border-b border-default">
                    <h2 class="font-semibold text-highlighted">{{ heading }}</h2>
                    <u-badge size="sm" color="primary" variant="subtle" :label="$t('tile_editor.quick_beta')" />
                    <span class="grow" />
                    <u-button
                        :icon="expanded ? 'i-lucide-minimize-2' : 'i-lucide-maximize-2'"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        :aria-label="expanded ? $t('tile_editor.quick_collapse') : $t('tile_editor.quick_expand')"
                        :title="expanded ? $t('tile_editor.quick_collapse') : $t('tile_editor.quick_expand')"
                        @click="expanded ? collapse() : expand()"
                    />
                    <u-button
                        icon="i-lucide-x"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        :aria-label="$t('common.close')"
                        @click="close"
                    />
                </header>

                <div class="overflow-y-auto overscroll-contain p-4 grid gap-4" :class="expanded ? 'sm:grid-cols-2 sm:gap-6' : ''">
                    <div class="space-y-4 min-w-0">
                        <!-- What the tile is. Snakes and ladders can also be dragged onto the board. -->
                        <div v-if="jumpTypes.length" class="grid grid-cols-3 gap-2" role="group" :aria-label="$t('tile_editor.tile_type')">
                            <button
                                type="button"
                                class="flex flex-col items-center gap-1 rounded-lg py-2 text-sm font-medium cursor-pointer"
                                :class="kindClass('NORMAL')"
                                :aria-pressed="kind === 'NORMAL'"
                                @click="showTask"
                            >
                                <u-icon name="i-lucide-scroll-text" class="size-8 p-1 text-muted" />
                                {{ $t('tile_editor.quick_task') }}
                            </button>
                            <button
                                v-for="type in jumpTypes"
                                :key="type"
                                type="button"
                                class="quick-fill-piece flex flex-col items-center gap-1 rounded-lg py-2 text-sm font-medium touch-none select-none cursor-grab active:cursor-grabbing"
                                :class="kindClass(type)"
                                :aria-pressed="kind === type"
                                :title="isPhone ? undefined : $t('tile_editor.quick_drag')"
                                @pointerdown="onGrab(type, $event)"
                                @click="onKind(type)"
                            >
                                <jump-piece :type="type" class="quick-fill-piece__art size-8" />
                                {{ $t(type === 'SNAKE' ? 'tile_editor.type_snake' : 'tile_editor.type_ladder') }}
                            </button>
                        </div>

                        <!-- What is on it now -->
                        <div v-if="kind !== 'NORMAL' || (!empty && !jumping)" class="flex items-center gap-3 min-h-11">
                            <jump-piece v-if="kind !== 'NORMAL'" :type="draft.type" class="size-9 shrink-0" />
                            <u-icon v-else-if="draft.free" name="i-lucide-star" class="size-7 text-warning shrink-0" />
                            <img v-else-if="draft.task?.icon_url" :src="draft.task.icon_url" alt="" class="size-9 object-contain shrink-0" />
                            <u-icon v-else name="i-lucide-scroll-text" class="size-7 text-muted shrink-0" />

                            <p class="grow min-w-0 text-sm font-medium text-highlighted line-clamp-2">{{ summary }}</p>

                            <u-button
                                v-if="kind !== 'NORMAL'"
                                color="neutral"
                                variant="outline"
                                size="sm"
                                :label="$t('tile_editor.quick_other_tile')"
                                @click="onPick(kind)"
                            />
                        </div>

                        <u-form-field v-if="named && !jumping && !draft.free" :label="$t(counting.countKey)" :ui="{ root: 'flex items-center justify-between gap-3', container: 'mt-0' }">
                            <u-input-number
                                ref="countField"
                                v-model="draft.count"
                                :min="1"
                                :max="1000"
                                class="w-32"
                                @keydown.enter.prevent="goNext"
                            />
                        </u-form-field>

                        <!-- Finding a task -->
                        <div v-if="kind === 'NORMAL' && !draft.free" class="space-y-2">
                            <u-input
                                ref="searchField"
                                v-model="search"
                                icon="i-lucide-search"
                                class="w-full"
                                role="combobox"
                                aria-controls="quick-fill-results"
                                :aria-expanded="options.length > 0"
                                :aria-activedescendant="options.length ? `quick-fill-option-${highlighted}` : undefined"
                                :aria-label="$t('tile_editor.search_wiki_placeholder')"
                                :placeholder="$t(named ? 'tile_editor.quick_search_other' : 'tile_editor.search_wiki_placeholder')"
                                :loading="loading || importing"
                                @update:model-value="onType"
                                @keydown.down.prevent="move(1)"
                                @keydown.up.prevent="move(-1)"
                                @keydown.enter.prevent="onEnter"
                            />

                            <div
                                v-if="search.trim()"
                                id="quick-fill-results"
                                role="listbox"
                                class="overflow-y-auto -mx-1.5 px-1.5"
                                :class="expanded ? 'max-h-72' : 'max-h-48'"
                            >
                                <button
                                    v-for="(option, i) in options"
                                    :id="`quick-fill-option-${i}`"
                                    :key="option.key"
                                    type="button"
                                    role="option"
                                    tabindex="-1"
                                    :aria-selected="i === highlighted"
                                    class="w-full flex items-center gap-3 rounded-md px-2 py-1.5 max-sm:min-h-11 text-left text-sm cursor-pointer"
                                    :class="i === highlighted ? 'bg-elevated text-highlighted' : ''"
                                    :disabled="importing"
                                    @pointermove="highlighted = i"
                                    @click="choose(option)"
                                >
                                    <img v-if="option.icon" :src="option.icon" alt="" class="size-6 object-contain shrink-0" />
                                    <u-icon v-else :name="option.result ? 'i-lucide-file-text' : 'i-lucide-pencil-line'" class="size-5 mx-0.5 text-muted shrink-0" />
                                    <span class="truncate">{{ option.label }}</span>
                                </button>
                                <p v-if="failed" class="text-xs text-error px-2 pt-1">{{ $t('tile_editor.wiki_unavailable') }}</p>
                            </div>

                            <div v-else-if="!named && shownSuggestions.length" class="space-y-1">
                                <p class="text-xs font-medium text-muted">{{ $t('tile_editor.quick_ideas') }}</p>
                                <div class="grid grid-cols-2 gap-1">
                                    <button
                                        v-for="task in shownSuggestions"
                                        :key="task.id"
                                        type="button"
                                        class="flex items-center gap-2 min-w-0 rounded-md px-2 py-1.5 max-sm:min-h-11 text-left text-sm cursor-pointer hover:bg-elevated focus-visible:bg-elevated"
                                        :title="task.title"
                                        @click="setTask(task)"
                                    >
                                        <img :src="task.icon_url" alt="" class="size-6 object-contain shrink-0" loading="lazy" />
                                        <span class="text-xs leading-tight line-clamp-2">{{ task.title }}</span>
                                    </button>
                                </div>
                                <u-button
                                    v-if="hasOtherIdeas"
                                    icon="i-lucide-dices"
                                    color="neutral"
                                    variant="ghost"
                                    size="xs"
                                    :label="$t('tile_editor.quick_other_ideas')"
                                    @click="rollSuggestions"
                                />
                            </div>
                        </div>

                        <u-switch
                            v-if="quick.kind === 'bingo'"
                            v-model="draft.free"
                            :label="$t('bingo.wildcard')"
                            class="border-t border-default pt-3"
                            @update:model-value="onFree"
                        />
                    </div>

                    <!-- Everything the small panel leaves out -->
                    <div v-if="expanded" class="quick-fill-extra space-y-4 min-w-0">
                        <u-form-field
                            v-if="kind !== 'NORMAL'"
                            :label="$t('tile_editor.target_tile')"
                            :description="$t('tile_editor.target_tile_desc', targetRange)"
                        >
                            <u-input-number
                                :model-value="draft.target + 1"
                                :min="targetRange.min"
                                :max="targetRange.max"
                                class="w-full"
                                @update:model-value="setTarget"
                            />
                        </u-form-field>

                        <template v-else-if="!jumping">
                            <u-form-field :label="$t('tile_editor.quick_title')" :description="$t('tile_editor.title_override_desc')">
                                <u-input v-model="draft.title" class="w-full" maxlength="255" :placeholder="draft.task?.title ?? ''" />
                            </u-form-field>

                            <u-form-field
                                v-if="named && !draft.free && counting.asksMinimum"
                                :label="$t('tile_editor.min_quantity')"
                                :description="$t('tile_editor.min_quantity_desc')"
                            >
                                <u-input-number v-model="draft.min" :min="1" :max="2147483647" class="w-full" />
                            </u-form-field>
                        </template>

                        <u-form-field v-if="quick.kind === 'bingo'" :label="$t('bingo.points_field')" :description="$t('bingo.points_desc')">
                            <u-input-number v-model="draft.points" :min="0" :max="1000" class="w-full" />
                        </u-form-field>
                    </div>
                </div>

                <footer class="flex items-center gap-2 shrink-0 px-2 py-2 border-t border-default">
                    <u-button
                        v-if="!empty"
                        icon="i-lucide-eraser"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        :label="$t('common.clear')"
                        @click="clear"
                    />
                    <span class="grow" />
                    <template v-if="changed">
                        <u-button
                            :color="next === null ? 'primary' : 'neutral'"
                            :variant="next === null ? 'solid' : 'outline'"
                            size="sm"
                            :label="$t('common.save')"
                            @click="saveAndClose"
                        />
                        <u-button
                            v-if="next !== null"
                            color="primary"
                            size="sm"
                            trailing-icon="i-lucide-arrow-right"
                            :label="$t('tile_editor.quick_save_next')"
                            @click="goNext"
                        />
                    </template>
                    <u-button
                        v-else-if="next !== null"
                        trailing-icon="i-lucide-arrow-right"
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        :label="$t(quick.kind === 'board' ? 'tile_editor.quick_next_tile' : 'tile_editor.quick_next_square')"
                        @click="goNext"
                    />
                    <u-button v-else color="neutral" variant="ghost" size="sm" :label="$t('common.close')" @click="close" />
                </footer>
            </section>
        </transition>

        <transition name="quick-fill-sheet">
            <section
                v-if="placing && isPhone"
                ref="placingSheet"
                data-quick-fill
                class="fixed z-[61] inset-x-0 bottom-0 bg-default ring ring-default shadow-xl rounded-t-xl p-4 space-y-4"
            >
                <div class="flex items-center gap-3" role="status">
                    <jump-piece :type="placing.type" class="size-10 shrink-0" />
                    <div class="min-w-0">
                        <p class="font-semibold text-highlighted">{{ placingTitle }}</p>
                        <p class="text-sm text-muted">{{ placingHint }}</p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <u-button block color="neutral" variant="outline" :label="$t('common.cancel')" @click="jumps.cancel()" />
                    <u-button
                        block
                        color="primary"
                        icon="i-lucide-check"
                        :disabled="!placing.chosen"
                        :label="$t(placing.type === 'SNAKE' ? 'tile_editor.quick_confirm_snake' : 'tile_editor.quick_confirm_ladder')"
                        @click="jumps.confirm()"
                    />
                </div>
            </section>
        </transition>

        <transition name="quick-fill-fade">
            <div
                v-if="placing && !isPhone"
                class="fixed z-[61] inset-x-0 bottom-6 flex justify-center px-4 pointer-events-none"
                role="status"
            >
                <div class="flex items-center gap-3 rounded-full bg-default ring ring-default shadow-xl pl-4 pr-1.5 py-1.5 text-sm font-medium">
                    {{ $t(placing.type === 'SNAKE' ? 'tile_editor.quick_place_snake' : 'tile_editor.quick_place_ladder') }}
                    <u-button
                        color="neutral"
                        variant="soft"
                        size="sm"
                        class="rounded-full pointer-events-auto"
                        :label="$t('common.cancel')"
                        @click="jumps.cancel()"
                    />
                </div>
            </div>
        </transition>
    </teleport>

    <u-modal
        v-model:open="quick.leaving"
        :title="$t('tile_editor.quick_unsaved_title')"
        :ui="{ overlay: 'z-[70]', content: 'z-[70] sm:max-w-sm', footer: 'flex-wrap justify-end gap-2' }"
    >
        <template #body>
            <p class="text-sm text-muted">{{ $t('tile_editor.quick_unsaved_desc', { name: heading }) }}</p>
        </template>
        <template #footer>
            <u-button color="error" variant="ghost" class="me-auto" :label="$t('tile_editor.quick_discard')" @click="discard" />
            <u-button color="neutral" variant="outline" :label="$t('tile_editor.quick_keep_editing')" @click="quick.leaving = false" />
            <u-button color="primary" :label="$t('common.save')" @click="saveLeaving" />
        </template>
    </u-modal>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import JumpPiece from '@/Components/JumpPiece.vue';
import { usePhone } from '@/Composables/usePhone';
import { useWikiTasks } from '@/Composables/useWikiTasks';
import { canHoldJump } from '@/Support/board';
import { DETAIL_CLOSES_IN, blankDraft, isEmptyDraft, isJump, placeBeside } from '@/Support/quickFill';
import { countingFor } from '@/Support/taskKind';

/**
 * Fills a tile or a bingo square from beside it. Expanding
 * grows the same panel into a dialog with the rest of the fields.
 */
const props = defineProps({
    /** What useQuickFill() returned. */
    quick: { type: Object, required: true },
    /** What useJumpPlacement() returned, on a board that has snakes and ladders. */
    jumps: { type: Object, default: null },
});

const PANEL_WIDTH = 340;
const EXPANDED_WIDTH = 720;
const HEADER = 80;

const panel = ref(null);
const searchField = ref(null);
const countField = ref(null);
const expanded = ref(false);
const isPhone = usePhone();
// Looking at tasks for a tile that still is a snake or ladder.
const lookingAtTasks = ref(false);
const highlighted = ref(0);
const draft = ref(blankDraft());

const isOpen = computed(() => props.quick.position !== null);
const placing = computed(() => props.jumps?.active ?? null);

const named = computed(() => Boolean(draft.value.task || draft.value.title));
const jumping = computed(() => isJump(draft.value));
const empty = computed(() => isEmptyDraft(draft.value));
const kind = computed(() => (jumping.value && !lookingAtTasks.value ? draft.value.type : 'NORMAL'));

const kindClass = (type) => (kind.value === type
    ? 'bg-primary/10 ring-2 ring-primary text-highlighted'
    : 'bg-elevated/60 hover:bg-elevated');
const counting = computed(() => countingFor(draft.value.task));
const next = computed(() => (isOpen.value ? props.quick.nextEmpty() : null));

const heading = computed(() => props.quick.nameOf(props.quick.position));

const summary = computed(() => {
    if (jumping.value) return trans(draft.value.type === 'SNAKE' ? 'tile_list.snake_to' : 'tile_list.ladder_to', { n: draft.value.target + 1 });

    return draft.value.title || draft.value.task?.title || trans('bingo.wildcard');
});

const placingTitle = computed(() => {
    const { type, from, over, chosen } = placing.value;
    const kind = type === 'SNAKE' ? 'snake' : 'ladder';

    return chosen
        ? trans(`tile_editor.quick_${kind}_route`, { from: from + 1, to: over + 1 })
        : trans(`tile_editor.quick_tap_${kind}`);
});

const placingHint = computed(() => {
    const { type, from, chosen } = placing.value;

    if (chosen) return trans('tile_editor.quick_tap_other');

    return trans(type === 'SNAKE' ? 'tile_editor.quick_tap_snake_hint' : 'tile_editor.quick_tap_ladder_hint', { n: from + 1 });
});

const jumpTypes = computed(() => (props.jumps && canHoldJump(props.quick.position, props.quick.total()) ? ['SNAKE', 'LADDER'] : []));

const targetRange = computed(() => (draft.value.type === 'SNAKE'
    ? { min: 1, max: props.quick.position }
    : { min: props.quick.position + 2, max: props.quick.total() }));

// ------------------------------------------------------------------ saving

const fingerprint = (value) => JSON.stringify({ ...value, task: value.task?.id ?? null });

const opened = ref('');
const changed = computed(() => isOpen.value && fingerprint(draft.value) !== opened.value);

watch(changed, (value) => {
    props.quick.unsaved = value;
}, { flush: 'sync' });

function commit() {
    if (!changed.value) return;

    props.quick.save(props.quick.position, { ...draft.value });
    opened.value = fingerprint(draft.value);
}

/** Leaves a number field first: it only hands over what was typed on blur. */
async function settleFields() {
    if (panel.value?.contains(document.activeElement)) document.activeElement.blur();
    await nextTick();
}

async function saveAndClose() {
    await settleFields();
    commit();
    close();
}

function saveLeaving() {
    commit();
    discard();
}

function discard() {
    props.quick.close({ force: true });
}

// ----------------------------------------------------------------- filling

const { search, results, loading, importing, failed, onSearch, importTask, reset } = useWikiTasks(() => props.quick.eventId());

// Enter pressed before the wiki answered: takes the first result when it does.
let enterWaiting = false;

const options = computed(() => {
    const term = search.value.trim();

    return [
        ...results.value.map((result) => ({ key: result.page_id, label: result.title, icon: result.icon_url, result })),
        ...(term ? [{ key: 'own', label: trans('tile_editor.quick_own_words', { text: term }), text: term }] : []),
    ];
});

function onType(value) {
    enterWaiting = false;
    highlighted.value = 0;
    onSearch(value);
}

watch(loading, (busy) => {
    if (busy || !enterWaiting) return;

    enterWaiting = false;
    if (results.value.length) choose(options.value[0]);
});

function move(step) {
    const count = options.value.length;

    if (!count) return;

    highlighted.value = (highlighted.value + step + count) % count;
    nextTick(() => document.getElementById(`quick-fill-option-${highlighted.value}`)?.scrollIntoView({ block: 'nearest' }));
}

function onEnter() {
    if (!search.value.trim()) return;

    if (loading.value) enterWaiting = true;
    else choose(options.value[highlighted.value]);
}

async function choose(option) {
    if (!option || importing.value) return;

    if (option.text) {
        fill({ task: null, title: option.text.slice(0, 255) });

        return;
    }

    const position = props.quick.position;
    const task = await importTask(option.result);

    if (task && props.quick.position === position) setTask(task);
}

function setTask(task) {
    suggestions.value = suggestions.value.filter((suggestion) => suggestion.id !== task.id);
    fill({ task, title: '' });
}

function change(changes) {
    draft.value = { ...draft.value, ...changes };
}

function fill(what) {
    change({ ...what, count: 1, min: 1, type: 'NORMAL', target: null, free: false });
    lookingAtTasks.value = false;
    reset();
    nextTick(() => focusOn(countField));
}

function findTask() {
    reset();
    loadSuggestions();
    nextTick(() => focusOn(searchField));
}

function showTask() {
    if (kind.value === 'NORMAL') return;

    lookingAtTasks.value = true;
    findTask();
}

/** Back to the snake or ladder it still is, or on to choosing where one leads. */
function onKind(type) {
    if (lookingAtTasks.value && draft.value.type === type) lookingAtTasks.value = false;
    else onPick(type);
}

function clear() {
    change(blankDraft(draft.value));
    findTask();
}

function onFree(free) {
    change({ free, ...(free ? { task: null, count: 1, min: 1 } : {}) });
    if (!free) findTask();
}

function setTarget(printed) {
    const { min, max } = targetRange.value;

    if (!Number.isInteger(printed) || printed < min || printed > max) return;

    draft.value.target = printed - 1;
}

// The panel changes size as it moves on, so the second tap of a double tap
// lands next to it, or on the next tile's own button.
const DOUBLE_TAP = 350;
let movedOnAt = -DOUBLE_TAP;

const isDoubleTap = () => performance.now() - movedOnAt < DOUBLE_TAP;

async function goNext(event) {
    if (event.type === 'click') {
        if (isDoubleTap()) return;
        movedOnAt = performance.now();
    }

    await settleFields();
    commit();

    if (next.value === null) close();
    else props.quick.open(next.value);
}

// ------------------------------------------------------------- suggestions

const suggestions = ref([]);
const ideasFound = ref(0);
let fetching = false;

const shownSuggestions = computed(() => suggestions.value.slice(0, expanded.value ? 12 : 6));
/** A short task list comes back the same every time, so there is nothing to offer. */
const hasOtherIdeas = computed(() => ideasFound.value > shownSuggestions.value.length);

async function loadSuggestions() {
    if (fetching || suggestions.value.length >= 6) return;

    fetching = true;

    try {
        const response = await fetch(`/events/${props.quick.eventId()}/tasks/suggestions`, { headers: { Accept: 'application/json' } });

        if (!response.ok) throw new Error(`task suggestions failed: ${response.status}`);

        suggestions.value = (await response.json()).tasks;
        ideasFound.value = suggestions.value.length;
    } catch (error) {
        console.error(error);
    } finally {
        fetching = false;
    }
}

function rollSuggestions() {
    suggestions.value = suggestions.value.slice(shownSuggestions.value.length);
    loadSuggestions();
}

// ------------------------------------------------------ snakes and ladders

function onGrab(type, event) {
    props.jumps.grab(type, props.quick.position, event);
}

function onPick(type) {
    props.jumps.pick(type, props.quick.position);
    // The board is what needs the keyboard now.
    if (panel.value?.contains(document.activeElement)) tileElement()?.querySelector('button')?.focus({ preventScroll: true });
}

const placingSheet = ref(null);

/** Centres the board in the room above the sheet, where all of it fits. */
watch(() => Boolean(placing.value?.picking && isPhone.value), async (picking) => {
    if (!picking) return;

    await nextTick();

    const board = tileElement()?.closest('[data-tile-scroller]')?.getBoundingClientRect();
    const floor = viewport.value.height - (placingSheet.value?.offsetHeight ?? 0);

    if (!board || (board.top >= HEADER && board.bottom <= floor) || board.height > floor - HEADER) return;

    window.scrollBy({ top: board.top - HEADER - (floor - HEADER - board.height) / 2, behavior: stillMotion() ? 'instant' : 'smooth' });
});

// ------------------------------------------------------- position and size

const spot = ref({ left: 0, top: 0 });
const viewport = ref({ width: 1280, height: 800 });

const panelWidth = computed(() => {
    if (isPhone.value) return viewport.value.width;

    return expanded.value ? Math.min(EXPANDED_WIDTH, viewport.value.width - 32) : PANEL_WIDTH;
});
const maxHeight = computed(() => viewport.value.height - (isPhone.value ? 48 : 20));

const tileElement = () => document.querySelector(`[data-tile-position="${props.quick.position}"]`);

function measure() {
    // The visual viewport, so a phone's keyboard does not cover the panel.
    const visual = window.visualViewport;

    viewport.value = {
        width: document.documentElement.clientWidth,
        height: Math.round((visual?.height ?? window.innerHeight) + (visual?.offsetTop ?? 0)),
    };
}

function settle() {
    const el = panel.value;

    if (!el) return;

    const size = { width: panelWidth.value, height: el.offsetHeight };

    if (isPhone.value) {
        spot.value = { left: 0, top: viewport.value.height - size.height };
    } else if (expanded.value) {
        spot.value = { left: (viewport.value.width - size.width) / 2, top: Math.max(10, (viewport.value.height - size.height) / 2) };
    } else {
        const tile = tileElement()?.getBoundingClientRect();

        if (tile) spot.value = placeBeside(tile, size, viewport.value);
    }
}

function reposition() {
    if (!isOpen.value) return;

    measure();
    nextTick(settle);
}

const stillMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Makes a change to the panel and glides it from where it was to where it ends up. */
async function morph(change) {
    const before = panel.value?.getBoundingClientRect();

    change();
    measure();
    await nextTick();
    settle();
    await nextTick();

    const el = panel.value;

    if (!before || !el || stillMotion()) return;

    const after = el.getBoundingClientRect();
    const frame = (rect) => ({ left: `${rect.left}px`, top: `${rect.top}px`, width: `${rect.width}px`, height: `${rect.height}px` });

    el.animate([frame(before), frame(after)], { duration: 320, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' });
}

const expand = () => morph(() => {
    expanded.value = true;
});
const collapse = () => morph(() => {
    expanded.value = false;
});

let sizes;

watch(panel, (el) => {
    sizes?.disconnect();
    if (!el) return;

    sizes = new ResizeObserver(() => {
        if (el.getAnimations().some((animation) => !(animation instanceof CSSTransition))) return;

        settle();
        // On a phone a taller panel climbs over the tile it is about.
        if (isPhone.value && !expanded.value && !placing.value) showTile();
    });
    sizes.observe(el);
});

// ------------------------------------------------------ opening and closing

const hasMouse = () => window.matchMedia('(hover: hover)').matches;

/** Not on a touch screen, where focusing a field brings the keyboard up over the board. */
function focusOn(field) {
    if (!hasMouse()) return;

    const el = field.value?.$el ?? field.value;
    const input = el?.matches?.('input') ? el : el?.querySelector?.('input');

    input?.focus({ preventScroll: true });
    input?.select();
}

function showTile() {
    const tile = tileElement();

    if (!tile || !panel.value) return;

    tile.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'instant' });

    const rect = tile.getBoundingClientRect();
    const floor = isPhone.value ? spot.value.top - 12 : viewport.value.height - 12;

    if (rect.bottom > floor) window.scrollBy({ top: rect.bottom - floor, behavior: 'instant' });
    else if (rect.top < HEADER) window.scrollBy({ top: rect.top - HEADER, behavior: 'instant' });
}

function load() {
    draft.value = props.quick.draftAt(props.quick.position);
    opened.value = fingerprint(draft.value);
    lookingAtTasks.value = false;
    highlighted.value = 0;
    enterWaiting = false;
    reset();

    if (isEmptyDraft(draft.value)) loadSuggestions();
}

watch(() => props.quick.position, async (position, previous) => {
    if (position === null) {
        expanded.value = false;

        return;
    }

    if (previous === null) {
        load();
        measure();
        await nextTick();
        settle();
        showTile();
        settle();
    } else {
        load();
        await nextTick();
        showTile();
        // `before` has to be where the panel is now, so the tile scrolls first.
        await morph(() => {});
    }

    const focusFirst = () => focusOn(empty.value ? searchField : countField);

    focusFirst();
    // Again after the context menu, which takes focus back as it closes.
    setTimeout(() => {
        if (isOpen.value && !panel.value?.contains(document.activeElement)) focusFirst();
    }, 60);
});

// Undone, or refused by the server: the board has something else on it now.
watch(() => props.quick.revision, () => {
    if (isOpen.value && !changed.value) load();
});

function close() {
    const tile = tileElement()?.querySelector('button') ?? tileElement();
    const hadFocus = panel.value?.contains(document.activeElement);

    props.quick.close();
    if (hadFocus && !isOpen.value) tile?.focus({ preventScroll: true });
}

// What was clicked while there were unsaved changes, followed once those are dealt with.
let goingTo = null;

watch(() => props.quick.leaving, (leaving) => {
    if (leaving || !goingTo) return;

    const target = goingTo;

    goingTo = null;
    if (!isOpen.value) setTimeout(() => target.click(), DETAIL_CLOSES_IN);
});

const OWN = '[data-quick-fill], [data-sonner-toast], [data-slot="viewport"], [role="menu"], [role="dialog"], li[role="alert"]';
const TAP = 10;

const listening = () => isOpen.value && !expanded.value && !placing.value;
const isOutside = (target) => !target.closest?.(OWN);

let pressed = null;

function onPointerDown(event) {
    pressed = listening() && !props.quick.leaving && !isDoubleTap() && isOutside(event.target) ? { x: event.clientX, y: event.clientY } : null;
}

const whatToFollow = (event) => (props.quick.unsaved && event.button === 0 ? event.target.closest?.('button, a[href]') : null);

/** On release and only without movement, so scrolling the board is not leaving. */
function onPointerUp(event) {
    const press = pressed;

    pressed = null;
    if (!press || !listening() || Math.hypot(event.clientX - press.x, event.clientY - press.y) > TAP) return;
    // Left to the click, which also opens that tile.
    if (event.target.closest?.('[data-tile-position]')) return;

    goingTo = whatToFollow(event);
    close();
}

/** A click on another tile goes on to open it, unless there is something to save first. */
function onOutsideClick(event) {
    if (!listening() || !isOutside(event.target)) return;

    // While leaving, this is the click of the press that asked to.
    if (isDoubleTap() || props.quick.leaving) {
        event.preventDefault();
        event.stopPropagation();

        return;
    }

    const tile = event.target.closest?.('[data-tile-position]');
    const isOpenTile = tile !== null && tile === tileElement();

    if (isOpenTile || props.quick.unsaved) {
        event.preventDefault();
        event.stopPropagation();
    }

    if (isOpenTile || (!tile && !props.quick.unsaved)) return;

    goingTo = whatToFollow(event);
    close();
}

function onBeforeUnload(event) {
    if (changed.value) event.preventDefault();
}

function onKeydown(event) {
    if (event.key !== 'Escape' || !isOpen.value || placing.value || props.quick.leaving || event.defaultPrevented) return;

    if (expanded.value) collapse();
    // After this key press, or it closes the question about unsaved changes too.
    else setTimeout(close);
}

function keepFocusInside(event) {
    if (!expanded.value) return;

    const stops = [...panel.value.querySelectorAll('button:not([disabled]):not([tabindex="-1"]), input:not([disabled]), a[href]')];
    const [first, last] = [stops[0], stops.at(-1)];

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('pointerup', onPointerUp, true);
    document.addEventListener('click', onOutsideClick, true);
    document.addEventListener('contextmenu', onOutsideClick, true);
    window.addEventListener('beforeunload', onBeforeUnload);
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('scroll', reposition, { capture: true, passive: true });
    window.addEventListener('resize', reposition);
    window.visualViewport?.addEventListener('resize', reposition);
});

onBeforeUnmount(() => {
    sizes?.disconnect();
    document.removeEventListener('pointerdown', onPointerDown, true);
    document.removeEventListener('pointerup', onPointerUp, true);
    document.removeEventListener('click', onOutsideClick, true);
    document.removeEventListener('contextmenu', onOutsideClick, true);
    window.removeEventListener('beforeunload', onBeforeUnload);
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('scroll', reposition, true);
    window.removeEventListener('resize', reposition);
    window.visualViewport?.removeEventListener('resize', reposition);
});
</script>
