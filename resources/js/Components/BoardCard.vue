<template>
    <Link
        :href="`/events/${board.id}`"
        class="group flex h-full min-w-0 flex-col overflow-hidden rounded-lg bg-default p-4 ring ring-default transition hover:ring-primary"
        :class="{ 'outline-2 outline-dashed outline-primary/70 -outline-offset-2': markUpcoming && upcoming }"
    >
        <div class="flex items-start justify-between gap-3 text-xs">
            <event-kind :event="board" class="min-w-0" />
            <event-status v-if="!grouped || upcoming || status === 'paused'" :event="board" :countdown="upcoming" class="shrink-0" />
        </div>

        <h3 class="mt-1.5 line-clamp-2 font-sans! text-base font-semibold text-highlighted break-words group-hover:text-primary">{{ board.title }}</h3>

        <div class="mt-1 flex grow gap-3">
            <div class="flex min-w-0 grow flex-col">
                <p v-if="board.start_date || board.end_date" class="text-sm text-muted">
                    <event-date-span :start="board.start_date" :end="board.end_date" date-only />
                </p>
                <p v-if="access" class="mt-1 flex items-center gap-1.5 text-sm text-muted">
                    <u-icon :name="access.icon" class="size-4 shrink-0" />
                    {{ $t(access.labelKey) }}
                </p>
                <div v-if="progress != null" class="mt-3 h-1.5 shrink-0 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full" :class="status === 'ended' ? 'bg-inverted/30' : 'bg-primary'" :style="{ width: `${progress}%` }" />
                </div>
                <div class="mt-auto flex min-w-0 items-center gap-2 pt-3 text-xs text-muted">
                    <span v-if="standing" class="truncate text-sm font-medium tabular-nums text-highlighted">{{ standing }}</span>
                    <template v-else-if="hosts.length">
                        <span class="flex shrink-0 -space-x-2">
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
                    </template>
                    <template v-if="board.participants != null">
                        <span v-if="standing || hosts.length" aria-hidden="true">·</span>
                        <span class="shrink-0">{{ participantsLabel }}</span>
                    </template>
                </div>
            </div>
            <event-art :event="board" class="-mt-4 -mr-3 -mb-5 size-28 shrink-0 self-end" />
        </div>
    </Link>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { transChoice } from 'laravel-vue-i18n';
import { eventStatus, BOARD_ACCESS_META } from '@/Support/board';
import EventArt from '@/Components/EventArt.vue';
import EventDateSpan from '@/Components/EventDateSpan.vue';
import EventKind from '@/Components/EventKind.vue';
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
