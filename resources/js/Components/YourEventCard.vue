<template>
    <Link
        :href="`/events/${event.id}`"
        class="flex h-full min-w-0 flex-col overflow-hidden rounded-lg bg-default/80 p-4 transition-colors"
        :class="ended ? 'outline-1 outline-dashed -outline-offset-1 outline-primary/40 hover:outline-primary' : 'ring ring-primary/30 hover:ring-primary'"
    >
        <span class="line-clamp-2 font-semibold break-words" :class="ended ? 'text-muted' : 'text-highlighted'">{{ event.title }}</span>
        <event-kind :event="event" class="mt-1 text-sm" />

        <div class="flex grow gap-3">
            <div class="flex min-w-0 grow flex-col gap-2">
                <p v-if="event.end_date" class="text-sm text-muted">{{ until[0] }}<event-time :at="event.end_date" date-only />{{ until[1] }}</p>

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
            </div>
            <event-art :event="event" class="-mt-4 -mr-3 -mb-5 size-28 shrink-0 self-end" />
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { splitAround } from '@/Support/eventTime';
import EventArt from '@/Components/EventArt.vue';
import EventKind from '@/Components/EventKind.vue';
import EventTime from '@/Components/EventTime.vue';

const props = defineProps({
    event: { type: Object, required: true },
});

const ended = computed(() => props.event.next.key === 'results');

const until = splitAround('boards.date_until', 'date');
const startsLabel = splitAround('events.next_starts', 'when');

const nextLabel = computed(() => {
    const { key, count } = props.event.next;

    if (count != null) return transChoice(`events.next_${key}`, count, { count });

    return trans(`events.next_${key}`);
});
</script>
