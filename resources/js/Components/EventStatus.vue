<template>
    <span class="inline-flex items-center gap-1.5 font-medium" :class="STYLE[status]?.text ?? 'text-muted'">
        <span class="size-2 rounded-full" :class="STYLE[status]?.dot ?? 'bg-inverted/40'" aria-hidden="true" />
        <event-time v-if="countdown && event.start_date" :at="event.start_date" relative capitalise />
        <template v-else>{{ $t(`boards.status_${status}`) }}</template>
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { eventStatus } from '@/Support/board';
import EventTime from '@/Components/EventTime.vue';

const props = defineProps({
    event: { type: Object, required: true },
    // Says when an upcoming event starts instead of "Upcoming".
    countdown: { type: Boolean, default: false },
});

const STYLE = {
    upcoming: { dot: 'bg-info', text: 'text-info' },
    live: { dot: 'bg-success', text: 'text-success' },
    paused: { dot: 'bg-warning', text: 'text-warning' },
};

const status = computed(() => eventStatus(props.event));
</script>
