<template>
    <div v-if="about || rules.length" class="space-y-3 text-sm text-muted">
        <p v-if="about" class="max-w-2xl text-pretty">{{ about }}</p>
        <ul v-if="rules.length" class="flex flex-wrap gap-x-6 gap-y-2" :aria-label="$t('board.information')">
            <li v-for="rule in rules" :key="rule.icon" class="flex items-start gap-2">
                <u-icon :name="rule.icon" class="mt-0.5 size-4 shrink-0" />
                <span>{{ rule.text }}</span>
            </li>
        </ul>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { hasCompactHeader } from '@/Support/board';

/** How this event is played, under the game. */
const props = defineProps({
    event: { type: Object, required: true },
    member: { type: Boolean, default: false },
    // `[{ icon, text }]`
    rules: { type: Array, default: () => [] },
});

// The compact header leaves the description out, so it is said here.
const about = computed(() => (hasCompactHeader(props.event, props.member) ? props.event.description : null));
</script>
