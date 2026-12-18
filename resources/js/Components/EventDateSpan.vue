<template>
    <span v-if="start && end" class="min-w-0">
        <event-time :at="start" /> – <event-time :at="end" />
    </span>
    <span v-else-if="start || end" class="min-w-0">
        {{ bound[0] }}<event-time :at="start ?? end" />{{ bound[1] }}
    </span>
    <span v-else>{{ $t('boards.no_dates') }}</span>
</template>

<script setup>
import { computed } from 'vue';
import EventTime from '@/Components/EventTime.vue';
import { splitAround } from '@/Support/eventTime';

const props = defineProps({
    start: { type: String, default: null },
    end: { type: String, default: null },
});

const bound = computed(() => splitAround(props.start ? 'boards.date_from' : 'boards.date_until', 'date'));
</script>
