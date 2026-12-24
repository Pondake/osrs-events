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
                    <your-events-section v-if="isAuthenticated && yoursFirst" :events="yours" :total="yoursTotal" />

                    <section aria-labelledby="community-events" class="space-y-4">
                        <div>
                            <h2 id="community-events" class="text-xl font-semibold text-highlighted">{{ $t('events.hub_community') }}</h2>
                            <p class="text-sm text-muted">{{ $t('events.hub_community_desc') }}</p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3 rounded-lg p-3 ring ring-default bg-default">
                            <client-only>
                                <u-select
                                    :model-value="type ?? ALL_TYPES"
                                    :items="typeOptions"
                                    :icon="typeMeta?.icon"
                                    :aria-label="$t('events.type_label')"
                                    class="w-full sm:w-52"
                                    @update:model-value="chooseType"
                                />
                                <template #fallback>
                                    <u-button
                                        :icon="typeMeta?.icon"
                                        :label="typeMeta?.label ?? $t('events.filter_all_types')"
                                        color="neutral"
                                        variant="outline"
                                        class="w-full sm:w-52"
                                    />
                                </template>
                            </client-only>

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

                        <p v-if="shown.length" class="text-sm text-muted">{{ countLabel }}</p>

                        <div v-if="!shown.length" class="text-center py-12 rounded-lg ring ring-default bg-default">
                            <u-icon :name="typeMeta?.icon ?? 'i-lucide-layout-grid'" class="size-10 text-dimmed mx-auto mb-3" />
                            <template v-if="typeMeta && !guildOnly">
                                <p class="px-4 text-lg font-semibold text-highlighted">{{ $t(status === 'open' && runsOwnOfType ? 'events.type_empty_except_yours' : `events.type_empty_${status}`, { type: typeMeta.label }) }}</p>
                                <p v-if="status === 'open' && isAuthenticated && !runsOwnOfType" class="px-4 mt-1 text-sm text-muted">
                                    {{ $t('events.type_empty_anywhere') }}
                                </p>
                            </template>
                            <p v-else class="text-sm text-muted">{{ $t('events.hub_community_empty') }}</p>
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

                        <template v-if="showSuggestions">
                            <div v-for="group in suggestions" :key="group.key" class="space-y-3 pt-4">
                                <h3 class="text-lg font-semibold text-highlighted">{{ $t(`events.suggested_${group.key}`) }}</h3>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <board-card v-for="board in group.events" :key="board.id" :board="board" mark-upcoming />
                                </div>
                            </div>
                        </template>
                    </section>

                    <your-events-section v-if="!yoursFirst && yours.length" :events="yours" :total="yoursTotal" />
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
import { router } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { useAuth } from '@/Composables/useAuth';
import { useGuides } from '@/Composables/useGuides';
import { eventStatus } from '@/Support/board';
import { EVENT_TYPES, eventTypeMeta, eventsHref } from '@/Support/eventTypes';
import BoardCard from '@/Components/BoardCard.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import SeoHead from '@/Components/SeoHead.vue';
import YourEventsSection from '@/Components/YourEventsSection.vue';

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
    type: { type: String, default: null },
    yours: { type: Array, default: () => [] },
    yoursTotal: { type: Number, default: 0 },
    runsOwnOfType: { type: Boolean, default: false },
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

const { battleshipOpen } = useGuides();

const typeMeta = computed(() => eventTypeMeta(props.type));

// A select item cannot hold null.
const ALL_TYPES = 'all';

const typeOptions = computed(() => [
    { value: ALL_TYPES, label: trans('events.filter_all_types') },
    ...EVENT_TYPES
        .filter((value) => value !== 'BATTLESHIP' || battleshipOpen.value || props.type === value)
        .map((value) => ({ value, icon: eventTypeMeta(value).icon, label: eventTypeMeta(value).label })),
]);

function chooseType(value) {
    router.get(eventsHref(value === ALL_TYPES ? null : value), {}, {
        only: ['type', 'runsOwnOfType'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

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

// Whoever follows a guide came for its type, so the filtered list leads, unless
// the only one open is their own. Read once: choosing a type moves nothing.
const yoursFirst = !props.type
    || (props.runsOwnOfType && !props.community.some((event) => event.type === props.type && isOpen(event)));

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
    .filter((event) => !props.type || event.type === props.type)
    .filter((event) => status.value === 'all' || (status.value === 'open') === isOpen(event))
    .filter((event) => !guildOnly.value || event.my_guild)
    .sort(comparators[sort.value]));

const showSuggestions = computed(() => props.type && !shown.value.length && !guildOnly.value && status.value !== 'closed');

const suggestions = computed(() => {
    const open = props.community
        .filter((event) => event.type !== props.type && isOpen(event))
        .sort(comparators.popular);

    return [
        { key: 'open', events: open.filter((event) => !event.my_guild).slice(0, 3) },
        { key: 'guild', events: open.filter((event) => event.my_guild).slice(0, 3) },
    ].filter((group) => group.events.length);
});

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
