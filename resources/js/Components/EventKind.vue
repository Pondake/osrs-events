<template>
    <p class="flex items-start gap-1.5 text-toned">
        <!-- As tall as one line of text, so it stays on the first when the text wraps. -->
        <span v-if="icon" class="flex h-lh shrink-0 items-center"><u-icon :name="icon" class="size-4 text-primary" /></span>
        <span class="min-w-0">{{ kind }}</span>
    </p>
</template>

<script setup>
import { computed } from 'vue';
import { eventKindLine, eventTypeMeta } from '@/Support/eventTypes';

const props = defineProps({
    event: { type: Object, required: true },
});

const icon = computed(() => eventTypeMeta(props.event.type)?.icon);
const kind = computed(() => eventKindLine(props.event));
</script>
