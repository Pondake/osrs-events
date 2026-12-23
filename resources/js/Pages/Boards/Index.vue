<template>
    <seo-head :options="seo" />

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <div class="flex flex-col items-start gap-4 mb-8 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-highlighted">{{ $t('events.hub_title') }}</h1>
                        <p class="text-sm text-muted mt-1">{{ $t('events.hub_subtitle') }}</p>
                    </div>

                    <u-button
                        v-if="canCreateBoards"
                        color="primary"
                        icon="i-lucide-plus"
                        :label="$t('admin.create_board')"
                        @click="showCreateModal = true"
                    />
                </div>

                <div class="space-y-10">
                    <section
                        v-if="isAuthenticated"
                        aria-labelledby="your-events"
                        class="rounded-xl p-4 sm:p-6 bg-primary/10 ring ring-primary/30"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                            <div>
                                <h2 id="your-events" class="text-xl font-semibold text-highlighted">{{ $t('events.hub_mine') }}</h2>
                                <p class="text-sm text-muted">{{ $t('events.hub_mine_desc') }}</p>
                            </div>
                            <u-button
                                v-if="yoursTotal > yours.length"
                                href="/my-events"
                                size="sm"
                                variant="ghost"
                                color="primary"
                                trailing-icon="i-lucide-arrow-right"
                                :label="$t('events.hub_mine_all', { count: yoursTotal })"
                            />
                        </div>

                        <div v-if="yours.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <your-event-card v-for="event in yours" :key="event.id" :event="event" />
                        </div>
                        <p v-else class="text-sm text-muted">{{ $t('events.hub_mine_empty') }}</p>
                    </section>

                    <section aria-labelledby="community-events" class="space-y-4">
                        <div>
                            <h2 id="community-events" class="text-xl font-semibold text-highlighted">{{ $t('events.hub_community') }}</h2>
                            <p class="text-sm text-muted">{{ $t('events.hub_community_desc') }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 rounded-lg p-3 ring ring-default bg-default">
                            <u-field-group>
                                <u-button
                                    v-for="option in statusOptions"
                                    :key="option.value"
                                    :label="option.label"
                                    :variant="status === option.value ? 'solid' : 'outline'"
                                    :color="status === option.value ? 'primary' : 'neutral'"
                                    :aria-pressed="status === option.value"
                                    @click="status = option.value"
                                />
                            </u-field-group>

                            <span :title="hasGuildEvents ? undefined : $t('events.filter_guild_none')">
                                <u-button
                                    icon="i-simple-icons-discord"
                                    :label="$t('events.filter_guild')"
                                    :variant="guildOnly ? 'solid' : 'outline'"
                                    color="neutral"
                                    :disabled="!hasGuildEvents"
                                    :aria-pressed="guildOnly"
                                    @click="guildOnly = !guildOnly"
                                />
                            </span>

                            <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
                                <span class="text-sm text-muted">{{ $t('events.sort_label') }}</span>
                                <u-field-group>
                                    <u-button
                                        v-for="option in sortOptions"
                                        :key="option.value"
                                        :label="option.label"
                                        :title="option.hint"
                                        :variant="sort === option.value ? 'solid' : 'outline'"
                                        :color="sort === option.value ? 'primary' : 'neutral'"
                                        :aria-pressed="sort === option.value"
                                        @click="sort = option.value"
                                    />
                                </u-field-group>
                            </div>
                        </div>

                        <p class="text-sm text-muted">{{ countLabel }}</p>

                        <div v-if="!shown.length" class="text-center py-12 rounded-lg ring ring-default bg-default">
                            <u-icon name="i-lucide-layout-grid" class="size-10 text-dimmed mx-auto mb-3" />
                            <p class="text-sm text-muted">{{ $t('events.hub_community_empty') }}</p>
                        </div>

                        <template v-else-if="guildOnly">
                            <div v-for="group in guildGroups" :key="group.id" class="space-y-3 pt-2">
                                <h3 class="flex items-center gap-2 text-lg font-semibold text-highlighted">
                                    <u-avatar :src="group.icon ?? undefined" :alt="group.name" size="sm" />
                                    {{ group.name }}
                                </h3>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <board-card v-for="board in group.events" :key="board.id" :board="board" mark-upcoming />
                                </div>
                            </div>
                        </template>

                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                            <board-card v-for="board in shown" :key="board.id" :board="board" mark-upcoming />
                        </div>
                    </section>
                </div>
            </u-container>
        </u-page>

        <client-only>
            <board-settings-modal v-model:open="showCreateModal" :board="null" />
        </client-only>
    </u-main>
</template>

<script setup>
import { computed, defineAsyncComponent, ref, onMounted } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { useAuth } from '@/Composables/useAuth';
import { eventStatus } from '@/Support/board';
import BoardCard from '@/Components/BoardCard.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import SeoHead from '@/Components/SeoHead.vue';
import YourEventCard from '@/Components/YourEventCard.vue';

const seo = {
    title: trans('seo.boards_title'),
    description: trans('seo.boards_desc'),
};

const breadcrumbs = [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events') },
];

// Dynamic import keeps BoardSettingsModal out of the SSR module graph; see ClientOnly.vue.
const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));

const props = defineProps({
    yours: { type: Array, default: () => [] },
    yoursTotal: { type: Number, default: 0 },
    community: { type: Array, default: () => [] },
});

const { canCreateBoards, isAuthenticated } = useAuth();
const showCreateModal = ref(false);

// `?create=1` lets a link elsewhere (the home page) open the create flow directly.
onMounted(() => {
    if (!canCreateBoards.value || new URLSearchParams(window.location.search).get('create') !== '1') return;

    showCreateModal.value = true;
    window.history.replaceState(window.history.state, '', window.location.pathname);
});

const status = ref('open');
const sort = ref('popular');
const guildOnly = ref(false);

const statusOptions = [
    { value: 'open', label: trans('events.filter_open') },
    { value: 'closed', label: trans('events.filter_closed') },
    { value: 'all', label: trans('events.filter_all') },
];

const sortOptions = [
    { value: 'popular', label: trans('events.sort_popular'), hint: trans('events.sort_popular_hint') },
    { value: 'recent', label: trans('events.sort_recent'), hint: trans('events.sort_recent_hint') },
    { value: 'ending', label: trans('events.sort_ending'), hint: trans('events.sort_ending_hint') },
];

const isOpen = (event) => eventStatus(event) !== 'ended' && event.access_mode !== 'INVITE';

const hasGuildEvents = computed(() => props.community.some((event) => event.my_guild));

const time = (date) => (date ? new Date(date).getTime() : 0);

const comparators = {
    popular: (a, b) => b.participants - a.participants || time(b.active_at) - time(a.active_at),
    recent: (a, b) => time(b.active_at) - time(a.active_at),
    // Over events sink to the bottom; an open-ended one sorts after every dated one.
    ending: (a, b) => {
        const rank = (e) => (eventStatus(e) === 'ended' ? 2 : e.end_date ? 0 : 1);
        return rank(a) - rank(b) || time(a.end_date) - time(b.end_date);
    },
};

const shown = computed(() => props.community
    .filter((event) => status.value === 'all' || (status.value === 'open') === isOpen(event))
    .filter((event) => !guildOnly.value || event.my_guild)
    .sort(comparators[sort.value]));

const guildGroups = computed(() => {
    const groups = new Map();

    for (const event of shown.value) {
        const { id, name, icon } = event.my_guild;
        if (!groups.has(id)) groups.set(id, { id, name, icon, events: [] });
        groups.get(id).events.push(event);
    }

    return [...groups.values()];
});

const countLabel = computed(() => transChoice('events.hub_community_count', shown.value.length, { count: shown.value.length }));
</script>
