<template>
    <Link
        :href="`/events/${event.id}`"
        class="relative z-0 overflow-hidden flex flex-col gap-3 h-full min-w-0 rounded-lg p-4 bg-default/80 transition-colors"
        :class="ended ? 'outline-1 outline-dashed -outline-offset-1 outline-primary/40 hover:outline-primary' : 'ring ring-primary/30 hover:ring-primary'"
    >
        <u-icon
            v-if="typeMeta"
            :name="typeMeta.icon"
            class="absolute -bottom-3 -right-3 -z-10 size-20 text-muted opacity-20 pointer-events-none"
        />
        <div class="flex items-center justify-between gap-3 min-w-0">
            <span class="font-semibold truncate min-w-0" :class="ended ? 'text-muted' : 'text-highlighted'">{{ event.title }}</span>
            <u-badge
                v-if="ended"
                :label="$t('boards.status_ended')"
                icon="i-lucide-flag"
                color="neutral"
                variant="subtle"
                size="sm"
                class="shrink-0"
            />
        </div>

        <p class="text-sm text-muted">{{ meta }}</p>

        <div v-if="event.progress != null" class="h-1.5 rounded-full bg-muted overflow-hidden">
            <div class="h-full rounded-full" :class="ended ? 'bg-inverted/30' : 'bg-primary'" :style="{ width: `${event.progress}%` }" />
        </div>

        <div class="flex flex-col gap-2 mt-auto text-sm">
            <span v-if="!ended" class="text-highlighted">{{ nextLabel }}</span>
            <span class="flex items-center gap-1 font-semibold" :class="ended ? 'text-toned' : 'text-primary'">
                {{ $t(`events.next_cta_${event.next.key}`) }}
                <u-icon name="i-lucide-arrow-right" class="size-4" />
            </span>
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { eventTypeMeta } from '@/Support/eventTypes';
import { formatBoardSize, formatDate, relativeTime } from '@/Support/board';

const props = defineProps({
    event: { type: Object, required: true },
});

const ended = computed(() => props.event.next.key === 'results');

const typeMeta = computed(() => eventTypeMeta(props.event.type));

const meta = computed(() => {
    const e = props.event;
    const parts = [typeMeta.value?.label];

    if (e.size) parts.push(formatBoardSize(e.size));
    else if (e.bingo_size) parts.push(`${e.bingo_size}×${e.bingo_size}`);

    if (e.end_date) parts.push(trans('boards.date_until', { date: formatDate(e.end_date) }));

    return parts.filter(Boolean).join(' · ');
});

const nextLabel = computed(() => {
    const { key, count } = props.event.next;

    if (key === 'starts') return trans('events.next_starts', { when: relativeTime(props.event.start_date) });
    if (count != null) return transChoice(`events.next_${key}`, count, { count });

    return trans(`events.next_${key}`);
});
</script>
