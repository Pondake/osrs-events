<template>
    <div v-if="pieces.length" class="isolate flex items-end">
        <u-avatar
            v-for="(p, i) in shown"
            :key="p.id"
            :src="p.avatarUrl ?? undefined"
            :alt="named ? p.name : undefined"
            :icon="named ? undefined : 'i-lucide-user'"
            :size="compact ? '2xs' : 'xs'"
            class="relative ring-2 ring-primary bg-elevated shadow-md"
            :class="[i > 0 ? '-ml-2 @min-[5.5rem]:-ml-1' : '', p.id === spotlightId ? 'board-spotlit-piece' : '']"
            :style="{ zIndex: shown.length - i }"
        />
        <span
            v-if="hidden"
            data-more-pieces
            class="relative z-10 -ml-1 px-1 font-semibold leading-none tabular-nums bg-elevated text-highlighted rounded-full flex items-center justify-center ring-2 ring-primary shadow-md"
            :class="compact ? 'min-w-4 h-4 text-[9px]' : 'min-w-5 h-5 text-[10px]'"
        >+{{ hidden }}</span>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    // [{ id, name, avatarUrl }], most important first: it lies on top and never ends up in the count
    pieces: { type: Array, default: () => [] },
    named: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
    spotlightId: { type: String, default: null },
});

// Three faces, or two and a count: either way one row, also on a 9×9.
const faces = computed(() => {
    if (props.compact) return 1;

    return props.pieces.length > 3 ? 2 : 3;
});

const shown = computed(() => props.pieces.slice(0, faces.value));
const hidden = computed(() => props.pieces.length - shown.value.length);
</script>
