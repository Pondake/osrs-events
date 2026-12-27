<template>
    <Head :title="$t('boards.mine_title')">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <!-- Stacks on a phone. Side by side, the title block was left
                     with a ~150px column and the description broke into
                     four ragged lines beside a button that needed none of
                     the room it was taking. -->
                <div class="flex flex-col items-start gap-4 mb-8 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-highlighted">{{ $t('boards.mine_title') }}</h1>
                        <p class="text-sm text-muted mt-1">{{ $t('boards.mine_subtitle') }}</p>
                    </div>

                    <u-button
                        v-if="canCreateBoards"
                        color="primary"
                        icon="i-lucide-plus"
                        :label="$t('admin.create_board')"
                        @click="showCreateModal = true"
                    />
                </div>

                <!-- Links, not a client-side toggle: each one is a real URL
                     the hub can point at, and it survives a refresh. -->
                <div class="flex flex-wrap items-center gap-2 mb-6">
                    <u-button
                        v-for="tab in filterTabs"
                        :key="tab.key"
                        :href="tab.href"
                        size="sm"
                        :color="filter === tab.key ? 'primary' : 'neutral'"
                        :variant="filter === tab.key ? 'solid' : 'outline'"
                        :label="`${tab.label} (${tab.count})`"
                    />
                </div>

                <div v-if="!boards.length" class="text-center py-16">
                    <u-icon name="i-lucide-layout-grid" class="size-12 text-muted mx-auto mb-4" />
                    <p class="text-lg font-medium">{{ $t('boards.mine_empty') }}</p>
                    <p class="text-sm text-muted mt-1 mb-6">{{ $t('boards.mine_empty_desc') }}</p>
                    <u-button href="/events" color="primary" icon="i-lucide-compass" :label="$t('boards.browse_all')" />
                </div>

                <div v-else class="space-y-10">
                    <section v-for="group in groups" :key="group.key" :aria-labelledby="`mine-${group.key}`">
                        <h2 :id="`mine-${group.key}`" class="mb-4 text-xl font-semibold text-highlighted">{{ $t(`boards.status_${group.key}`) }}</h2>
                        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                            <board-card
                                v-for="entry in group.entries"
                                :key="entry.board.id"
                                :board="{ ...entry.board, participants: entry.participants }"
                                :standing="standingOf(entry)"
                                :progress="progressOf(entry)"
                                grouped
                            />
                        </div>
                    </section>
                </div>

                <section v-if="deleted.length" class="mt-12">
                    <h2 class="text-xl font-bold text-highlighted mb-4">{{ $t('boards.mine_deleted') }}</h2>
                    <ul class="divide-y divide-default rounded-lg ring ring-default bg-default">
                        <li v-for="event in deleted" :key="event.id" class="flex items-center justify-between gap-4 px-4 py-3">
                            <div class="min-w-0">
                                <Link :href="`/events/${event.id}`" class="block truncate font-medium hover:text-primary max-sm:min-h-11 max-sm:content-center">{{ event.title }}</Link>
                                <p v-if="event.purge_at" class="text-xs text-muted">{{ $t('boards.mine_deleted_purge', { when: formatDate(event.purge_at) }) }}</p>
                            </div>
                            <u-button
                                size="sm"
                                color="neutral"
                                variant="outline"
                                icon="i-lucide-undo-2"
                                :label="$t('admin.event_restore')"
                                :loading="restoringId === event.id"
                                @click="restore(event)"
                            />
                        </li>
                    </ul>
                </section>
            </u-container>
        </u-page>

        <client-only>
            <board-settings-modal v-model:open="showCreateModal" :board="null" />
        </client-only>
    </u-main>
</template>

<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { useAuth } from '@/Composables/useAuth';
import BoardCard from '@/Components/BoardCard.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import { eventStatus, formatDate } from '@/Support/board';

const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));

const props = defineProps({
    boards: { type: Array, required: true },
    // Events this user owns and deleted, until they are erased.
    deleted: { type: Array, default: () => [] },
    filter: { type: String, default: 'all' },
    counts: { type: Object, default: () => ({ all: 0, hosted: 0, playing: 0 }) },
});

const breadcrumbs = [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: trans('boards.mine_title') },
];

const groups = computed(() => {
    const byStatus = { live: [], upcoming: [], ended: [] };

    for (const entry of props.boards) {
        const status = eventStatus(entry.board);
        byStatus[status === 'paused' ? 'live' : status]?.push(entry);
    }

    return Object.entries(byStatus)
        .map(([key, entries]) => ({ key, entries }))
        .filter((group) => group.entries.length);
});

function standingOf({ progress, card, standing }) {
    if (progress) return trans('boards.progress_tile', progress);
    if (standing?.rank) return `#${standing.rank} ${trans('events.of_participants', { count: standing.participants })}`;
    if (standing) return trans(standing.error ? `events.error_${standing.error}` : 'events.pending_sync');
    if (card?.completed.length) return trans('bingo.squares_done', { done: card.completed.length, total: card.size ** 2 });

    return null;
}

function progressOf({ progress, card }) {
    if (progress) return progress.pct;

    return card?.completed.length ? Math.round((card.completed.length / card.size ** 2) * 100) : null;
}

const filterTabs = computed(() => [
    { key: 'all', label: trans('events.mine_filter_all'), count: props.counts.all, href: '/my-events' },
    { key: 'hosted', label: trans('events.mine_filter_hosted'), count: props.counts.hosted, href: '/my-events?filter=hosted' },
    { key: 'playing', label: trans('events.mine_filter_playing'), count: props.counts.playing, href: '/my-events?filter=playing' },
]);

const { canCreateBoards } = useAuth();
const showCreateModal = ref(false);

const restoringId = ref(null);

function restore(event) {
    restoringId.value = event.id;

    router.post(`/events/${event.id}/restore`, {}, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => { restoringId.value = null; },
    });
}
</script>
