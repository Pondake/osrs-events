<template>
    <div v-if="pieces.length" class="isolate flex" title="" @pointerenter="spread" @pointerover="point" @pointerleave="collapse">
        <!-- The empty title keeps the tile's own tooltip from opening next to the card. -->
        <u-avatar-group size="2xs" :max="faces" :ui="{ base: baseClass }">
            <u-avatar
                v-for="p in pieces"
                :key="p.id"
                :src="p.avatarUrl ?? undefined"
                :alt="named ? p.name : undefined"
                :icon="named ? undefined : 'i-lucide-user'"
                :class="p.id === spotlightId ? 'board-spotlit-piece' : ''"
            />
        </u-avatar-group>

        <u-popover
            v-if="target"
            mode="hover"
            :open="settled"
            :reference="target.element"
            :content="{ side: 'bottom', sideOffset: 6 }"
            :ui="{ content: 'z-[60] p-2.5 max-w-64 pointer-events-none' }"
        >
            <template #content>
                <div v-if="target.piece" class="flex items-center gap-2.5 min-w-0" data-piece-card>
                    <u-avatar :src="target.piece.avatarUrl ?? undefined" :alt="target.piece.name" size="md" />
                    <div class="min-w-0">
                        <p class="flex items-center gap-1.5 text-sm font-semibold text-highlighted">
                            <span class="truncate">{{ target.piece.name }}</span>
                            <span v-if="target.piece.isYou" class="text-xs text-primary font-medium shrink-0">{{ $t('board.detail_you') }}</span>
                        </p>
                        <p v-if="target.piece.rank" class="text-xs text-muted">{{ $t('board.piece_rank', { rank: target.piece.rank }) }}</p>
                    </div>
                </div>

                <div v-else data-piece-card>
                    <ul class="grid gap-x-3 gap-y-1 text-xs" :class="listed.length > 5 ? 'grid-cols-2' : ''">
                        <li v-for="p in listed" :key="p.id" class="flex items-center gap-1.5 min-w-0">
                            <u-avatar :src="p.avatarUrl ?? undefined" :alt="p.name" size="3xs" />
                            <span class="truncate">{{ p.name }}</span>
                        </li>
                    </ul>
                    <p v-if="hidden.length > listed.length" class="mt-1.5 text-xs text-muted">{{ $t('board.detail_more', { count: hidden.length - listed.length }) }}</p>
                </div>
            </template>
        </u-popover>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    // [{ id, name, avatarUrl, isYou, rank }], most important first: it lies on top and never ends up in the count
    pieces: { type: Array, default: () => [] },
    named: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
    spotlightId: { type: String, default: null },
});

const SPREAD_MS = 150;
const LISTED = 20;

// Three faces, or two and a count: either way one row, also on a 9×9.
const faces = computed(() => {
    if (props.compact) return 1;

    return props.pieces.length > 3 ? 2 : 3;
});

const hidden = computed(() => props.pieces.slice(faces.value));
const listed = computed(() => hidden.value.slice(0, LISTED));

const isSpread = ref(false);
// The card waits for the faces to stop moving, or it flickers along with them.
const settled = ref(false);
const target = ref(null);
let settleTimer;

const baseClass = computed(() => [
    'ring ring-primary bg-elevated shadow-md transition-[margin] duration-150 motion-reduce:transition-none @min-[5.5rem]:size-5.5',
    isSpread.value ? 'me-0.5 @min-[5.5rem]:me-1' : '-me-2',
    hidden.value.length ? 'first:z-1 first:[&_span]:text-highlighted first:tracking-tighter' : '',
    hidden.value.length > 99 ? 'first:text-[8px]' : hidden.value.length ? 'first:text-[9px]' : '',
].join(' '));

function spread(event) {
    if (event.pointerType !== 'mouse') return;

    isSpread.value = true;
    clearTimeout(settleTimer);
    settleTimer = setTimeout(() => (settled.value = true), SPREAD_MS + 30);
}

function point(event) {
    if (event.pointerType !== 'mouse' || ! props.named) return;

    const element = event.target.closest('[data-slot="base"]');

    if (! element || element === target.value?.element) return;

    // The group renders its children back to front, with the count first.
    const index = element.parentElement.children.length - 1 - [...element.parentElement.children].indexOf(element);

    target.value = { element, piece: index < faces.value ? props.pieces[index] : null };
}

function collapse() {
    clearTimeout(settleTimer);
    isSpread.value = false;
    settled.value = false;
    target.value = null;
}

// Somebody rolled away or arrived: the faces have shifted under the pointer.
watch(() => props.pieces.map((p) => p.id).join(), collapse);

onBeforeUnmount(() => clearTimeout(settleTimer));
</script>
