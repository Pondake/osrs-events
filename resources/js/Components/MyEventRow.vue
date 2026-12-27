<template>
    <Link :href="`/events/${entry.board.id}`" class="group flex min-w-0 transition-colors hover:bg-elevated/50">
        <img
            v-if="image"
            :src="image"
            alt=""
            width="960"
            height="540"
            loading="lazy"
            class="w-24 shrink-0 object-cover sm:w-40"
            :class="{ 'opacity-60 grayscale': ended }"
        >
        <div class="flex min-w-0 grow flex-col gap-x-6 gap-y-2 p-3 sm:flex-row sm:items-center sm:px-5 sm:py-4">
            <div class="min-w-0 grow">
                <h2 class="line-clamp-2 font-sans! text-base font-semibold break-words group-hover:text-primary" :class="ended ? 'text-muted' : 'text-highlighted'">{{ entry.board.title }}</h2>
                <p class="mt-0.5 text-sm text-muted">{{ kind }}</p>
                <p class="text-sm text-muted">
                    <event-date-span :start="entry.board.start_date" :end="entry.board.end_date" date-only />
                </p>
            </div>

            <div class="flex shrink-0 items-center justify-between gap-3 text-sm sm:w-44 sm:flex-col sm:items-end sm:gap-1">
                <event-status :event="entry.board" />
                <span v-if="standing" class="text-right text-muted tabular-nums">{{ standing }}</span>
                <u-progress v-if="entry.progress" :model-value="entry.progress.pct" size="xs" class="hidden sm:flex" />
            </div>
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { eventStatus } from '@/Support/board';
import { eventTypeImage } from '@/Support/eventFormats';
import { eventKindLine } from '@/Support/eventTypes';
import EventDateSpan from '@/Components/EventDateSpan.vue';
import EventStatus from '@/Components/EventStatus.vue';

// One event as BoardController::mine() sends it.
const props = defineProps({
    entry: { type: Object, required: true },
});

const image = computed(() => eventTypeImage(props.entry.board.type));
const kind = computed(() => eventKindLine(props.entry.board));
const ended = computed(() => eventStatus(props.entry.board) === 'ended');

/** Where you stand, or how many take part when you only host it. */
const standing = computed(() => {
    const { progress, card, standing: race, participants } = props.entry;

    if (progress) return trans('boards.progress_tile', progress);
    if (race?.rank) return `#${race.rank} ${trans('events.of_participants', { count: race.participants })}`;
    if (race) return trans(race.error ? `events.error_${race.error}` : 'events.pending_sync');
    if (card?.completed.length) return trans('bingo.squares_done', { done: card.completed.length, total: card.size ** 2 });

    return participants ? trans('participants.count', { count: participants }) : null;
});
</script>
