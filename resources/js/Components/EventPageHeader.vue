<template>
    <div class="event-band overflow-x-clip">
        <u-container class="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 pt-3 pb-5 lg:gap-x-12 lg:grid-rows-[auto_auto_auto_auto_1fr] lg:pt-5 lg:pb-8">
            <Link href="/events" class="col-span-2 flex min-h-11 items-center gap-1.5 justify-self-start text-sm text-muted hover:text-highlighted lg:col-span-1 lg:min-h-8">
                <u-icon name="i-lucide-arrow-left" class="size-4 shrink-0" />
                {{ $t('nav.events') }}
            </Link>

            <div class="col-span-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm font-medium lg:col-span-1 lg:col-start-1 lg:mt-2">
                <span v-if="typeMeta" class="inline-flex items-center gap-1.5 text-primary">
                    <u-icon :name="typeMeta.icon" class="size-4 shrink-0" />
                    {{ typeMeta.label }}
                </span>
                <beta-badge v-if="typeMeta?.beta" />

                <!-- The dot is also where the live channel reports itself:
                     it beats while the stream is healthy and turns amber
                     when the numbers on the page may be behind. -->
                <span v-if="status !== 'deleted'" class="inline-flex items-center gap-2" :class="TEXT[status]" :title="liveTitle">
                    <span class="relative flex size-2.5">
                        <span v-if="pulsing" class="absolute inline-flex size-full animate-ping rounded-full opacity-60" :class="dotClass" />
                        <span class="relative inline-flex size-2.5 rounded-full" :class="dotClass" />
                    </span>
                    <span v-if="when">{{ when.label[0] }}<event-time :at="when.at" relative />{{ when.label[1] }}</span>
                    <span v-else>{{ $t(`boards.status_${status}`) }}</span>
                    <span v-if="status === 'live' && streaming && stale" class="text-xs font-normal text-muted">{{ $t('events.reconnecting') }}</span>
                </span>
            </div>

            <div class="col-start-1 min-w-0 self-center">
                <!-- The `!` beats Nuxt UI's unlayered h1 size. -->
                <h1 class="mt-1.5 text-2xl! leading-tight! font-bold text-balance break-words text-highlighted sm:text-4xl!" :class="{ 'lg:text-5xl!': !compact }">{{ event.title }}</h1>
            </div>

            <!-- The picture the event has on its card. Every drawing leaves
                 room around itself, hence the negative margins. -->
            <event-art :event="event" loading="eager" class="col-start-2 -my-3 -mr-3 size-24 self-center sm:size-36 lg:row-span-5 lg:row-start-1 lg:mr-4 lg:self-center" :class="compact ? 'lg:size-52' : 'lg:size-76'" />

            <div class="col-span-2 min-w-0 lg:col-span-1 lg:col-start-1">
                <p v-if="event.description && !compact" class="mt-2 max-w-2xl text-pretty text-muted">{{ event.description }}</p>

                <p class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm text-muted">
                    <Link
                        :href="`/events/${event.id}/participants`"
                        class="relative text-highlighted underline decoration-(--ui-border-accented) underline-offset-4 before:absolute before:inset-x-0 before:-inset-y-3 hover:decoration-primary"
                    >{{ people }}</Link>
                    <span v-if="hosts">{{ $t('events.hosted_by', { names: hosts }) }}</span>
                    <slot name="meta" />
                    <event-date-span v-if="showDates" :start="event.start_date" :end="event.end_date" />
                </p>

                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <p v-if="standing" class="mr-3 flex items-baseline gap-2 text-sm text-muted" :class="{ 'basis-full sm:basis-auto': host }">
                        <span class="font-osrs-game text-3xl leading-none text-primary">{{ ordinal(standing.rank) }}</span>
                        {{ $tChoice(event.mode === 'TEAM' ? 'events.of_teams' : 'events.of_players', standing.total, { count: standing.total }) }}
                    </p>
                    <slot name="actions" />
                    <share-event-button v-if="status !== 'deleted'" :event="event" :visits="shareVisits" />
                    <slot name="more" />
                </div>
            </div>
        </u-container>
    </div>
</template>

<script setup>
import { computed, onMounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { eventStatus, hasCompactHeader, ordinal } from '@/Support/board';
import { eventTypeMeta } from '@/Support/eventTypes';
import { splitAround } from '@/Support/eventTime';
import { reportShareVisit } from '@/Support/shareVisit';
import BetaBadge from '@/Components/BetaBadge.vue';
import EventArt from '@/Components/EventArt.vue';
import EventDateSpan from '@/Components/EventDateSpan.vue';
import EventTime from '@/Components/EventTime.vue';
import ShareEventButton from '@/Components/ShareEventButton.vue';

const props = defineProps({
    event: { type: Object, required: true },
    // The live channel's own state, from useEventStream on the page.
    streaming: { type: Boolean, default: false },
    stale: { type: Boolean, default: false },
    shareVisits: { type: Number, default: null },
    // Plays in it or runs it: gets the short header, a visitor the full introduction.
    member: { type: Boolean, default: false },
    host: { type: Boolean, default: false },
    // `{ rank, total }` of the viewer, or null for anyone not playing.
    standing: { type: Object, default: null },
});

onMounted(() => reportShareVisit(props.event.id));

const MAX_HOSTS = 3;

const compact = computed(() => hasCompactHeader(props.event, props.member));

const typeMeta = computed(() => eventTypeMeta(props.event.type));
const status = computed(() => eventStatus(props.event));

/** The moment that matters now: when it starts, ends or ended. */
const when = computed(() => {
    const { start_date: start, end_date: end, closed_at: closed } = props.event;

    if (status.value === 'upcoming') return { at: start, label: splitAround('events.starts_when', 'when') };
    if (status.value === 'live' && end) return { at: end, label: splitAround('events.ends_when', 'when') };
    if (status.value === 'ended' && (closed ?? end)) return { at: closed ?? end, label: splitAround('events.ended_when', 'when') };

    return null;
});

// Running and ended events say their one date above, on hover or tap.
const showDates = computed(() => ['upcoming', 'paused', 'deleted'].includes(status.value) && (props.event.start_date || props.event.end_date));

const people = computed(() => {
    const { participants = 0, teams = 0, mode } = props.event;
    const players = transChoice('boards.player_count', participants, { count: participants });

    if (mode !== 'TEAM' || !teams) return players;
    const sides = transChoice('events.team_count', teams, { count: teams });

    return participants ? `${sides}, ${players}` : sides;
});

const hosts = computed(() => {
    const names = (props.event.authors ?? []).map(({ user }) => user.nickname ?? user.discord_username);
    const rest = names.length - MAX_HOSTS;

    return rest > 0 ? `${names.slice(0, MAX_HOSTS).join(', ')} +${rest}` : names.join(', ');
});

/** Beats only while the event is running AND the stream is healthy. */
const pulsing = computed(() => status.value === 'live' && props.streaming && ! props.stale);

const liveTitle = computed(() => {
    if (status.value !== 'live') return undefined;
    if (props.stale) return trans('events.reconnecting');

    return props.streaming ? trans('events.auto_updating') : trans('events.not_updating');
});

const DOT = { upcoming: 'bg-info', live: 'bg-success', paused: 'bg-warning', ended: 'bg-(--ui-text-dimmed)' };
const TEXT = { upcoming: 'text-info', live: 'text-success', paused: 'text-warning', ended: 'text-muted' };

const dotClass = computed(() => (status.value === 'live' && ! pulsing.value ? 'bg-warning' : DOT[status.value]));
</script>

<style scoped>
.event-band {
    position: relative;
    isolation: isolate;
}

/* A layer of its own, so the fade at the bottom leaves the text alone. */
.event-band::before {
    --band: color-mix(in oklab, var(--ui-bg-elevated) 60%, transparent);
    content: '';
    position: absolute;
    inset: 0;
    z-index: -1;
    background: var(--band);
    mask-image: linear-gradient(to bottom, #000 calc(100% - 10rem), transparent);
}

/* Beside the container AppBackground draws its shapes: the band runs out into
   them instead of covering them with a hard edge. Same width as there. */
@media (min-width: 1361px) {
    .event-band::before {
        --gutter: calc(50% - var(--ui-container) / 2);
        background: linear-gradient(
            90deg,
            transparent max(0px, calc(var(--gutter) - 160px)),
            var(--band) var(--gutter),
            var(--band) calc(100% - var(--gutter)),
            transparent min(100%, calc(100% - var(--gutter) + 160px))
        );
    }
}
</style>
