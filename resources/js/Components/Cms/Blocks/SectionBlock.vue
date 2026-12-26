<template>
    <section :class="[spacingClass, align === 'center' ? 'text-center' : '']">
        <h2 v-if="title" class="text-2xl font-bold text-highlighted text-balance">{{ title }}</h2>
        <p v-if="description" class="mt-2 text-muted leading-relaxed">{{ description }}</p>
        <!-- Child blocks, rendered by PageRenderer into this slot. -->
        <div class="mt-4 space-y-4 first:mt-0">
            <slot />
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, default: null },
    description: { type: String, default: null },
    align: { type: String, default: 'left' },
    spacing: { type: String, default: 'normal' },
});

const spacingClass = computed(() => (props.spacing === 'compact' ? 'my-10 sm:my-12 first:mt-0 last:mb-0' : 'my-14 sm:my-16 first:mt-0 last:mb-0'));
</script>
