<template>
    <Link
        :href="`/events/${board.id}`"
        class="group flex h-full min-w-0 overflow-hidden rounded-lg bg-default ring ring-default transition hover:ring-primary sm:flex-col"
        :class="{ 'outline-2 outline-dashed outline-primary/70 -outline-offset-2': markUpcoming && upcoming }"
    >
        <img
            v-if="image"
            :src="image"
            alt=""
            width="960"
            height="540"
            loading="lazy"
            class="w-24 shrink-0 object-cover sm:aspect-video sm:w-full"
            :class="{ 'opacity-60 grayscale': status === 'ended' }"
        >
        <div class="flex min-w-0 grow flex-col p-3 sm:p-4">
            <div class="flex items-start justify-between gap-3 text-xs">
                <span class="min-w-0 text-muted">{{ kind }}</span>
                <event-status v-if="!grouped || upcoming || status === 'paused'" :event="board" :countdown="upcoming" class="shrink-0" />
            </div>

            <h3 class="mt-1.5 line-clamp-2 font-sans! text-base font-semibold text-highlighted break-words group-hover:text-primary">{{ board.title }}</h3>

            <p v-if="board.start_date || board.end_date" class="mt-1 text-sm text-muted">
                <event-date-span :start="board.start_date" :end="board.end_date" date-only />
            </p>
            <p v-if="access" class="mt-1 flex items-center gap-1.5 text-sm text-muted">
                <u-icon :name="access.icon" class="size-4 shrink-0" />
                {{ $t(access.labelKey) }}
            </p>

            <div v-if="progress != null" class="mt-3 h-1.5 shrink-0 overflow-hidden rounded-full bg-muted">
                <div class="h-full rounded-full" :class="status === 'ended' ? 'bg-inverted/30' : 'bg-primary'" :style="{ width: `${progress}%` }" />
            </div>

            <div class="mt-auto flex items-center justify-between gap-3 pt-3 text-xs text-muted">
                <span v-if="standing" class="min-w-0 truncate text-sm font-medium tabular-nums text-highlighted">{{ standing }}</span>
                <span v-else class="flex min-w-0 items-center gap-2">
                    <span v-if="hosts.length" class="flex shrink-0 -space-x-2">
                        <u-avatar
                            v-for="host in hosts.slice(0, 3)"
                            :key="host.id"
                            :src="host.avatar ?? undefined"
                            :alt="host.name"
                            size="2xs"
                            class="ring-2 ring-bg"
                        />
                    </span>
                    <span class="truncate">{{ hosts.map((host) => host.name).join(', ') }}</span>
                </span>
                <span v-if="board.participants != null" class="shrink-0">{{ participantsLabel }}</span>
            </div>
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { transChoice } from 'laravel-vue-i18n';
import { eventStatus, BOARD_ACCESS_META } from '@/Support/board';
import { eventTypeImage } from '@/Support/eventFormats';
import { eventKindLine } from '@/Support/eventTypes';
import EventDateSpan from '@/Components/EventDateSpan.vue';
import EventStatus from '@/Components/EventStatus.vue';

const props = defineProps({
    board: { type: Object, required: true },
    // Community list: an upcoming event gets a dashed edge and a countdown.
    markUpcoming: { type: Boolean, default: false },
    // Under a heading that already says running, upcoming or ended.
    grouped: { type: Boolean, default: false },
    // My events: where you stand, in the hosts' place, and how far along you are in percent.
    standing: { type: String, default: null },
    progress: { type: Number, default: null },
});

const image = computed(() => eventTypeImage(props.board.type));
const kind = computed(() => eventKindLine(props.board));
const status = computed(() => eventStatus(props.board));
const upcoming = computed(() => (props.markUpcoming || props.grouped) && status.value === 'upcoming');
const access = computed(() => (props.board.access_mode === 'OPEN' ? null : BOARD_ACCESS_META[props.board.access_mode]));

const hosts = computed(() => (props.board.authors ?? []).map(({ id, user }) => ({
    id,
    name: user.nickname ?? user.discord_username,
    avatar: user.avatar_url,
})));

const participantsLabel = computed(() => transChoice(
    upcoming.value ? 'boards.signed_up_count' : 'boards.player_count',
    props.board.participants,
    { count: props.board.participants },
));
</script>
