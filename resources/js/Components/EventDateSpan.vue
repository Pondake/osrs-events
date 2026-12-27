<template>
    <span v-if="start && end" class="min-w-0">
        <event-time :at="start" :date-only="dateOnly" /> – <event-time :at="end" :date-only="dateOnly" />
    </span>
    <span v-else-if="start || end" class="min-w-0">
        {{ bound[0] }}<event-time :at="start ?? end" :date-only="dateOnly" />{{ bound[1] }}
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
    dateOnly: { type: Boolean, default: false },
});

const bound = computed(() => splitAround(props.start ? 'boards.date_from' : 'boards.date_until', 'date'));
</script>
