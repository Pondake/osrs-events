<template>
    <!-- Decoration: the title next to it already says what the event is. -->
    <img :src="files[art.item]" alt="" width="320" height="320" loading="lazy" decoding="async" class="pointer-events-none select-none" :class="{ '-scale-x-100': art.mirrored }" />
</template>

<script setup>
import { computed } from 'vue';
import { eventArt } from '@/Support/eventArt';
import files from '@/event-art.json';

const props = defineProps({
    // Reads id, type, title, art_title, metric and description.
    event: { type: Object, required: true },
});

const art = computed(() => eventArt(props.event));
</script>
