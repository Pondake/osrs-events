<template>
    <seo-head :options="seo" />

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-highlighted">{{ $t('leaderboard.global_title') }}</h1>
                        <p class="text-sm text-muted mt-1 max-w-2xl">{{ $t('leaderboard.global_subtitle') }}</p>
                    </div>

                    <div v-if="years.length" class="flex flex-wrap gap-1 rounded-lg bg-elevated p-1" :aria-label="$t('leaderboard.global_period')">
                        <a
                            v-for="option in periods"
                            :key="option.label"
                            :href="option.href"
                            class="flex min-h-11 items-center rounded-md px-3 text-sm font-medium sm:min-h-9"
                            :class="option.active ? 'bg-primary text-[#1c1919]' : 'text-muted hover:text-highlighted'"
                            :aria-current="option.active ? 'page' : undefined"
                        >{{ option.label }}</a>
                    </div>
                </div>

                <div role="tablist" class="mt-8 flex flex-wrap gap-1 border-b border-default">
                    <button
                        v-for="item in tabs"
                        :key="item.key"
                        type="button"
                        role="tab"
                        :aria-selected="tab === item.key"
                        class="-mb-px min-h-11 cursor-pointer border-b-2 px-4 text-sm font-semibold"
                        :class="tab === item.key ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-highlighted'"
                        @click="tab = item.key"
                    >{{ item.label }}</button>
                </div>

                <template v-if="tab !== 'fame'">
                    <u-alert
                        v-if="viewerHidden"
                        class="mt-6"
                        color="neutral"
                        variant="subtle"
                        icon="i-lucide-eye-off"
                        :title="$t('leaderboard.global_hidden_title')"
                        :description="$t('leaderboard.global_hidden_desc')"
                        :actions="[{ label: $t('settings.nav_privacy'), href: '/settings/privacy', color: 'neutral', variant: 'outline' }]"
                    />

                    <div v-else-if="current.me" class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg bg-primary/10 px-4 py-3 ring ring-primary/30">
                        <span class="text-xl font-bold text-primary">#{{ current.me.rank }}</span>
                        <span>{{ $t('leaderboard.global_you') }}, <strong>{{ unitText(current.me.value) }}</strong></span>
                        <span v-if="current.me.behind" class="text-sm text-muted">
                            {{ $t('leaderboard.global_behind', { amount: unitText(current.me.behind) }) }}
                        </span>
                    </div>

                    <div v-if="!current.entries.length" class="mt-6 rounded-lg bg-default px-5 py-12 text-center ring ring-default">
                        <u-icon name="i-lucide-trophy" class="mx-auto mb-3 size-10 text-dimmed" />
                        <p class="text-sm text-muted">{{ $t('leaderboard.global_empty') }}</p>
                    </div>

                    <template v-else>
                        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div
                                v-for="entry in podium"
                                :key="entry.name"
                                class="rounded-xl bg-default p-4 ring"
                                :class="entry.rank === 1 ? 'ring-primary/50' : 'ring-default'"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <span class="flex size-8 items-center justify-center rounded-full font-bold text-[#1c1919]" :class="medal(entry.rank)">{{ entry.rank }}</span>
                                    <span v-if="detailText(entry)" class="text-xs text-muted">{{ detailText(entry) }}</span>
                                </div>
                                <div class="mt-4 flex items-center gap-3">
                                    <u-avatar :alt="entry.name" size="lg" />
                                    <span class="truncate text-base font-semibold" :class="{ 'text-primary': entry.isViewer }">{{ entry.name }}</span>
                                </div>
                                <p class="mt-4 font-osrs text-3xl font-bold text-primary">
                                    {{ formatMetricValue(entry.value) }}
                                    <span class="font-sans text-sm font-medium text-muted">{{ unitWord(entry.value) }}</span>
                                </p>
                            </div>
                        </div>

                        <ul v-if="rest.length" class="mt-6 divide-y divide-default rounded-lg bg-default ring ring-default">
                            <li
                                v-for="entry in rest"
                                :key="entry.name"
                                class="flex items-center gap-3 px-4 py-2.5"
                                :class="{ 'bg-primary/10': entry.isViewer }"
                            >
                                <span class="w-10 shrink-0 text-center font-bold text-muted">{{ entry.rank }}</span>
                                <u-avatar :alt="entry.name" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-medium">{{ entry.name }}</div>
                                    <div v-if="detailText(entry)" class="text-xs text-muted">{{ detailText(entry) }}</div>
                                </div>
                                <span class="shrink-0 font-bold tabular-nums">{{ formatMetricValue(entry.value) }}</span>
                            </li>
                        </ul>

                        <p v-if="current.total > current.entries.length" class="mt-3 text-center text-sm text-muted">
                            {{ $t('leaderboard.global_top_of', { shown: current.entries.length, total: current.total }) }}
                        </p>
                    </template>
                </template>

                <template v-else>
                    <div class="mt-6 flex flex-col items-start gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="max-w-2xl text-sm text-muted">{{ $t('leaderboard.global_fame_desc') }}</p>
                        <div class="flex gap-1 rounded-lg bg-elevated p-1">
                            <button
                                v-for="option in fameKinds"
                                :key="option.key"
                                type="button"
                                class="min-h-11 cursor-pointer rounded-md px-3 text-sm font-medium sm:min-h-9"
                                :class="fameKind === option.key ? 'bg-primary text-[#1c1919]' : 'text-muted hover:text-highlighted'"
                                :aria-pressed="fameKind === option.key"
                                @click="fameKind = option.key"
                            >{{ option.label }}</button>
                        </div>
                    </div>

                    <div v-if="!records.length" class="mt-6 rounded-lg bg-default px-5 py-12 text-center ring ring-default">
                        <u-icon name="i-lucide-award" class="mx-auto mb-3 size-10 text-dimmed" />
                        <p class="text-sm text-muted">{{ $t('leaderboard.global_fame_empty') }}</p>
                    </div>

                    <div v-else class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div v-for="record in records" :key="record.metric" class="flex flex-col gap-3 rounded-xl bg-default p-4 ring ring-default">
                            <div class="flex items-center gap-2">
                                <img v-if="metricIconUrl(record.metric, record.kind)" :src="metricIconUrl(record.metric, record.kind)" alt="" class="size-6 object-contain" />
                                <span class="font-semibold">{{ metricLabel(record.metric, record.kind) }}</span>
                            </div>
                            <p class="font-osrs text-2xl font-bold text-primary">
                                +{{ formatMetricValue(record.gained) }}
                                <span class="font-sans text-sm font-medium text-muted">{{ record.kind === 'boss' ? $t('leaderboard.global_kc') : $t('leaderboard.global_xp') }}</span>
                            </p>
                            <p :class="record.name ? 'font-medium' : 'italic text-muted'" class="truncate">
                                <span :class="{ 'text-primary': record.isViewer }">{{ record.name ?? $t('leaderboard.global_deleted_player') }}</span>
                            </p>
                            <p class="border-t border-default pt-3 text-xs text-muted">
                                <a :href="`/events/${record.eventId}`" class="underline-offset-2 hover:underline">{{ record.eventTitle }}</a>
                                · {{ formatDate(record.endedAt) }}
                            </p>
                        </div>
                    </div>
                </template>

                <p class="mt-10 text-sm text-muted">
                    {{ $t('leaderboard.global_footer') }}
                    <a href="/settings/privacy" class="text-primary underline-offset-2 hover:underline">{{ $t('leaderboard.global_footer_link') }}</a>
                </p>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import { computed, ref } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import { formatMetricValue, metricIconUrl, metricLabel } from '@/Support/metrics';
import { formatDate } from '@/Support/board';

const props = defineProps({
    boards: { type: Object, required: true },
    fame: { type: Array, required: true },
    years: { type: Array, required: true },
    year: { type: Number, default: null },
    viewerHidden: { type: Boolean, default: false },
});

const seo = {
    title: trans('seo.leaderboards_title'),
    description: trans('seo.leaderboards_desc'),
};

const breadcrumbs = [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.leaderboards') },
];

const tabs = [
    { key: 'tiles', label: trans('leaderboard.global_tab_tiles') },
    { key: 'played', label: trans('leaderboard.global_tab_played') },
    { key: 'hosted', label: trans('leaderboard.global_tab_hosted') },
    { key: 'fame', label: trans('leaderboard.global_tab_fame') },
];

const tab = ref('tiles');

const periods = computed(() => [
    { label: trans('leaderboard.global_all_time'), href: '/leaderboards', active: props.year === null },
    ...props.years.map((y) => ({ label: String(y), href: `/leaderboards?year=${y}`, active: props.year === y })),
]);

const current = computed(() => props.boards[tab.value] ?? { entries: [], total: 0, me: null });
const podium = computed(() => current.value.entries.slice(0, 3));
const rest = computed(() => current.value.entries.slice(3));

const fameKinds = [
    { key: 'skill', label: trans('leaderboard.global_skills') },
    { key: 'boss', label: trans('leaderboard.global_bosses') },
];
const fameKind = ref('skill');
const records = computed(() => props.fame.filter((record) => record.kind === fameKind.value));

function unitWord(count) {
    return transChoice(tab.value === 'tiles' ? 'leaderboard.global_unit_tiles' : 'leaderboard.global_unit_events', count);
}

function unitText(count) {
    return `${formatMetricValue(count)} ${unitWord(count)}`;
}

function detailText(entry) {
    if (!entry.detail) return null;

    return trans('leaderboard.global_tiles_split', { snakes: entry.detail.snakes, bingo: entry.detail.bingo });
}

const MEDALS = { 1: 'bg-amber-400', 2: 'bg-stone-300', 3: 'bg-orange-400' };

function medal(rank) {
    return MEDALS[rank] ?? 'bg-stone-500';
}
</script>
