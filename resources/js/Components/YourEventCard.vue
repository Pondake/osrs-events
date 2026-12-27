<template>
    <Link
        :href="`/events/${event.id}`"
        class="relative z-0 flex h-full min-w-0 flex-col gap-2 overflow-hidden rounded-lg bg-default/80 p-4 transition-colors"
        :class="ended ? 'outline-1 outline-dashed -outline-offset-1 outline-primary/40 hover:outline-primary' : 'ring ring-primary/30 hover:ring-primary'"
    >
        <u-icon
            v-if="typeIcon"
            :name="typeIcon"
            class="absolute -bottom-3 -right-3 -z-10 size-20 text-muted opacity-20 pointer-events-none"
        />
        <div>
            <span class="line-clamp-2 font-semibold break-words" :class="ended ? 'text-muted' : 'text-highlighted'">{{ event.title }}</span>
            <p class="mt-0.5 text-sm text-muted">{{ meta }}</p>
            <p v-if="event.end_date" class="text-sm text-muted">{{ until[0] }}<event-time :at="event.end_date" date-only />{{ until[1] }}</p>
        </div>

        <div v-if="event.progress != null" class="h-1.5 shrink-0 rounded-full bg-muted overflow-hidden">
            <div class="h-full rounded-full" :class="ended ? 'bg-inverted/30' : 'bg-primary'" :style="{ width: `${event.progress}%` }" />
        </div>

        <div class="mt-auto flex flex-col gap-1 text-sm">
            <span v-if="!ended && event.next.key === 'starts'" class="text-highlighted">{{ startsLabel[0] }}<event-time :at="event.start_date" relative />{{ startsLabel[1] }}</span>
            <span v-else-if="!ended" class="text-highlighted">{{ nextLabel }}</span>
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
import { eventKindLine, eventTypeMeta } from '@/Support/eventTypes';
import { splitAround } from '@/Support/eventTime';
import EventTime from '@/Components/EventTime.vue';

const props = defineProps({
    event: { type: Object, required: true },
});

const ended = computed(() => props.event.next.key === 'results');

const typeIcon = computed(() => eventTypeMeta(props.event.type)?.icon);
const meta = computed(() => eventKindLine(props.event));

const until = splitAround('boards.date_until', 'date');
const startsLabel = splitAround('events.next_starts', 'when');

const nextLabel = computed(() => {
    const { key, count } = props.event.next;

    if (count != null) return transChoice(`events.next_${key}`, count, { count });

    return trans(`events.next_${key}`);
});
</script>
