<template>
    <Head :title="$t('settings.nav_admin_plugin_activity')" />

    <admin-layout current="plugin" :title="$t('settings.nav_admin_plugin_activity')" :description="$t('plugin_activity.subtitle')">
        <nav class="flex gap-1 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-1 border-b border-default">
            <button
                v-for="key in periods"
                :key="key"
                type="button"
                class="flex min-h-11 items-center px-3 py-2 rounded-t-md text-sm shrink-0 whitespace-nowrap border-b-2 -mb-px transition-colors sm:min-h-0"
                :class="period === key ? 'border-primary text-highlighted font-medium' : 'border-transparent text-muted hover:text-highlighted'"
                :aria-pressed="period === key"
                @click="selectPeriod(key)"
            >
                {{ $t(`plugin_activity.period_${key}`) }}
            </button>
        </nav>

        <u-alert v-if="mode === 'off'" color="warning" variant="subtle" icon="i-lucide-plug-zap" :description="$t('plugin_activity.mode_off')" />
        <u-alert v-else-if="mode === 'testing'" color="neutral" variant="subtle" icon="i-lucide-flask-conical">
            <template #description>
                {{ $t('plugin_activity.mode_testing') }}
                <a href="/admin/plugin-tests" class="text-primary hover:underline focus-visible:outline-2 focus-visible:outline-primary rounded">{{ $t('settings.nav_admin_plugin_tests') }}</a>
            </template>
        </u-alert>

        <div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
            <u-page-card v-for="tile in tiles" :key="tile.key" :to="tile.to" variant="subtle" class="min-w-0">
                <div class="flex items-center gap-2 min-w-0">
                    <u-icon :name="tile.icon" class="size-4 shrink-0" :class="tile.iconClass" />
                    <span class="text-xs text-muted truncate">{{ tile.label }}</span>
                </div>
                <div class="text-2xl font-semibold text-highlighted tabular-nums mt-1">{{ tile.value }}</div>
                <p v-if="tile.hint" class="text-xs text-muted mt-0.5">{{ tile.hint }}</p>
            </u-page-card>
        </div>

        <u-card>
            <template #header>
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <span class="font-semibold">{{ $t(`plugin_activity.timeline_${report.timeline.unit}`) }}</span>
                    <span class="flex items-center gap-3 text-xs text-muted">
                        <span class="flex items-center gap-1"><span class="size-2.5 rounded-sm bg-primary" />{{ $t('plugin_activity.legend_ok') }}</span>
                        <span class="flex items-center gap-1"><span class="size-2.5 rounded-sm bg-error" />{{ $t('plugin_activity.legend_failed') }}</span>
                    </span>
                </div>
            </template>

            <div v-if="report.summary.requests" class="flex items-end gap-px h-32" role="img" :aria-label="$t('plugin_activity.timeline_label')">
                <div
                    v-for="slot in report.timeline.slots"
                    :key="slot.start"
                    class="flex-1 min-w-0 h-full flex flex-col justify-end"
                    :title="slotTitle(slot)"
                >
                    <div class="bg-error rounded-t-sm" :style="{ height: barHeight(slot.failed) }" />
                    <div class="bg-primary" :class="{ 'rounded-t-sm': !slot.failed }" :style="{ height: barHeight(slot.ok) }" />
                </div>
            </div>
            <p v-else class="text-sm text-muted">{{ $t('plugin_activity.no_requests') }}</p>
            <div v-if="report.summary.requests" class="flex justify-between text-xs text-dimmed mt-1 tabular-nums">
                <span>{{ slotLabel(report.timeline.slots[0]) }}</span>
                <span>{{ slotLabel(report.timeline.slots.at(-1)) }}</span>
            </div>
        </u-card>

        <u-card>
            <template #header>
                <span class="font-semibold">{{ $t('plugin_activity.failures_title') }}</span>
            </template>

            <div v-if="report.failures.length" class="overflow-x-auto -mx-4 sm:mx-0">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr>
                            <th class="px-3 py-2 font-medium">{{ $t('plugin_activity.col_status') }}</th>
                            <th class="px-3 py-2 font-medium">{{ $t('plugin_activity.col_endpoint') }}</th>
                            <th class="px-3 py-2 font-medium text-right">{{ $t('plugin_activity.col_times') }}</th>
                            <th class="px-3 py-2 font-medium text-right">{{ $t('plugin_activity.col_accounts') }}</th>
                            <th class="px-3 py-2 font-medium">{{ $t('plugin_activity.col_last_error') }}</th>
                            <th class="px-3 py-2 font-medium whitespace-nowrap">{{ $t('plugin_activity.col_last_seen') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.failures" :key="`${row.source}-${row.status}-${row.endpoint}`" class="border-t border-default align-top">
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2 whitespace-nowrap">
                                    <u-badge :label="row.status === -1 ? '—' : String(row.status)" :color="row.status >= 500 || row.status === -1 ? 'error' : 'warning'" variant="subtle" size="sm" class="tabular-nums" />
                                    <span>{{ statusLabel(row.status) }}</span>
                                </div>
                                <p class="text-xs text-muted mt-0.5">{{ $t(`plugin_activity.source_${row.source}`) }}</p>
                            </td>
                            <td class="px-3 py-2 font-mono text-xs">{{ row.endpoint }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.requests }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.accounts }}</td>
                            <td class="px-3 py-2 text-xs text-muted min-w-48 break-words">{{ row.lastError ?? '—' }}</td>
                            <td class="px-3 py-2 text-xs whitespace-nowrap tabular-nums">{{ formatTimestamp(row.lastSeenAt) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-muted">{{ $t('plugin_activity.no_failures') }}</p>
        </u-card>

        <u-card>
            <template #header>
                <span class="font-semibold">{{ $t('plugin_activity.accounts_title') }}</span>
            </template>

            <div v-if="report.accounts.length" class="overflow-x-auto -mx-4 sm:mx-0">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr>
                            <th
                                v-for="column in accountColumns"
                                :key="column.key"
                                class="px-1 py-1 font-medium"
                                :class="{ 'text-right': column.numeric }"
                                :aria-sort="sortKey === column.key ? (sortDesc ? 'descending' : 'ascending') : 'none'"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 min-h-11 px-2 rounded whitespace-nowrap hover:text-highlighted focus-visible:outline-2 focus-visible:outline-primary sm:min-h-8"
                                    :class="{ 'text-highlighted': sortKey === column.key, 'flex-row-reverse': column.numeric }"
                                    @click="sortBy(column)"
                                >
                                    {{ $t(column.label) }}
                                    <u-icon :name="sortIcon(column.key)" class="size-3.5 shrink-0" :class="{ 'opacity-40': sortKey !== column.key }" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="account in sortedAccounts" :key="account.id" class="border-t border-default">
                            <td class="px-3 py-1">
                                <user-hover-card :user="account">
                                    <u-link :to="`/admin/users/${account.id}`" raw class="flex items-center gap-2 min-h-11 min-w-0 hover:underline">
                                        <u-avatar :src="account.avatarUrl ?? undefined" :alt="account.name" size="xs" />
                                        <span class="truncate">{{ account.name }}</span>
                                    </u-link>
                                </user-hover-card>
                            </td>
                            <td class="px-3 py-2 font-mono text-xs whitespace-nowrap">{{ account.version ?? '—' }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number(account.ok + account.failed) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums" :class="{ 'text-error': account.failed }">{{ account.failed }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ account.reports }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ account.claims }}</td>
                            <td class="px-3 py-2 text-xs whitespace-nowrap tabular-nums">{{ formatTimestamp(account.lastSeenAt) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="text-sm text-muted">{{ $t('plugin_activity.no_accounts') }}</p>
        </u-card>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <u-card>
                <template #header>
                    <span class="font-semibold">{{ $t('plugin_activity.endpoints_title') }}</span>
                </template>

                <table v-if="report.endpoints.length" class="w-full text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr>
                            <th class="py-2 pr-3 font-medium">{{ $t('plugin_activity.col_endpoint') }}</th>
                            <th class="py-2 px-3 font-medium text-right">{{ $t('plugin_activity.col_requests') }}</th>
                            <th class="py-2 px-3 font-medium text-right">{{ $t('plugin_activity.col_average') }}</th>
                            <th class="py-2 pl-3 font-medium text-right">{{ $t('plugin_activity.col_slowest') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.endpoints" :key="row.endpoint" class="border-t border-default">
                            <td class="py-2 pr-3 font-mono text-xs">{{ row.endpoint }}</td>
                            <td class="py-2 px-3 text-right tabular-nums">{{ number(row.requests) }}</td>
                            <td class="py-2 px-3 text-right tabular-nums">{{ $t('plugin_activity.ms', { ms: row.averageMs }) }}</td>
                            <td class="py-2 pl-3 text-right tabular-nums" :class="{ 'text-warning': row.maxMs >= 10000 }">{{ $t('plugin_activity.ms', { ms: row.maxMs }) }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-muted">{{ $t('plugin_activity.no_requests') }}</p>
            </u-card>

            <u-card>
                <template #header>
                    <span class="font-semibold">{{ $t('plugin_activity.versions_title') }}</span>
                </template>

                <table v-if="report.versions.length" class="w-full text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr>
                            <th class="py-2 pr-3 font-medium">{{ $t('plugin_activity.col_version') }}</th>
                            <th class="py-2 px-3 font-medium text-right">{{ $t('plugin_activity.col_accounts') }}</th>
                            <th class="py-2 px-3 font-medium text-right">{{ $t('plugin_activity.col_requests') }}</th>
                            <th class="py-2 pl-3 font-medium text-right">{{ $t('plugin_activity.col_failed') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in report.versions" :key="row.version ?? 'none'" class="border-t border-default">
                            <td class="py-2 pr-3 font-mono text-xs">{{ row.version ?? $t('plugin_activity.version_unknown') }}</td>
                            <td class="py-2 px-3 text-right tabular-nums">{{ row.accounts }}</td>
                            <td class="py-2 px-3 text-right tabular-nums">{{ number(row.ok + row.failed) }}</td>
                            <td class="py-2 pl-3 text-right tabular-nums" :class="{ 'text-error': row.failed }">{{ row.failed }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-sm text-muted">{{ $t('plugin_activity.no_requests') }}</p>
            </u-card>
        </div>

        <p class="text-xs text-muted">{{ $t('plugin_activity.footnote', { days: retentionDays }) }}</p>
    </admin-layout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/Components/AdminLayout.vue';
import UserHoverCard from '@/Components/UserHoverCard.vue';
import { formatTimestamp } from '@/Support/audit';

const props = defineProps({
    mode: { type: String, required: true },
    period: { type: String, required: true },
    periods: { type: Array, required: true },
    retentionDays: { type: Number, required: true },
    report: { type: Object, required: true },
});

const KNOWN_STATUSES = [-1, 401, 403, 404, 422, 429, 500, 502, 503, 504];

const summary = computed(() => props.report.summary);

// A fixed locale, so SSR and the browser print the same digits.
const number = (value) => new Intl.NumberFormat('en-US').format(value);

const successRate = computed(() => {
    if (!summary.value.requests) return '—';
    return `${Math.floor((summary.value.ok / summary.value.requests) * 1000) / 10}%`;
});

const tiles = computed(() => [
    { key: 'connected', label: trans('plugin_activity.tile_connected'), value: summary.value.connected, to: '/admin/users?role=plugin', icon: 'i-lucide-plug', iconClass: 'text-primary' },
    { key: 'active', label: trans('plugin_activity.tile_active'), value: summary.value.activeAccounts, icon: 'i-lucide-users', iconClass: 'text-primary' },
    { key: 'requests', label: trans('plugin_activity.tile_requests'), value: number(summary.value.requests), icon: 'i-lucide-arrow-left-right', iconClass: 'text-primary' },
    {
        key: 'success',
        label: trans('plugin_activity.tile_success'),
        value: successRate.value,
        hint: summary.value.failed ? trans('plugin_activity.tile_failed_hint', { count: summary.value.failed }) : null,
        icon: summary.value.failed ? 'i-lucide-triangle-alert' : 'i-lucide-circle-check',
        iconClass: summary.value.failed ? 'text-warning' : 'text-success',
    },
    { key: 'reports', label: trans('plugin_activity.tile_reports'), value: number(summary.value.reports), hint: summary.value.doubted ? trans('plugin_activity.tile_doubted_hint', { count: summary.value.doubted }) : null, icon: 'i-lucide-send', iconClass: 'text-primary' },
    { key: 'claims', label: trans('plugin_activity.tile_claims'), value: number(summary.value.claims), icon: 'i-lucide-check-check', iconClass: 'text-success' },
]);

const peak = computed(() => Math.max(1, ...props.report.timeline.slots.map((slot) => slot.ok + slot.failed)));

function barHeight(count) {
    return count ? `${Math.max(2, (count / peak.value) * 100)}%` : '0';
}

// Sliced from the ISO string like formatTimestamp, so SSR and the browser agree.
function slotLabel(slot) {
    return props.report.timeline.unit === 'hour' ? slot.start.slice(11, 16) : slot.start.slice(0, 10);
}

function slotTitle(slot) {
    return trans('plugin_activity.slot_title', { time: slotLabel(slot), ok: slot.ok, failed: slot.failed });
}

function statusLabel(status) {
    return KNOWN_STATUSES.includes(status)
        ? trans(`plugin_activity.status_${status === -1 ? 'none' : status}`)
        : trans('plugin_activity.status_other');
}

const accountColumns = [
    { key: 'name', label: 'plugin_activity.col_account', value: (a) => a.name.toLowerCase() },
    { key: 'version', label: 'plugin_activity.col_version', value: (a) => a.version ?? '' },
    { key: 'requests', label: 'plugin_activity.col_requests', numeric: true, value: (a) => a.ok + a.failed },
    { key: 'failed', label: 'plugin_activity.col_failed', numeric: true, value: (a) => a.failed },
    { key: 'reports', label: 'plugin_activity.col_reports', numeric: true, value: (a) => a.reports },
    { key: 'claims', label: 'plugin_activity.col_claims', numeric: true, value: (a) => a.claims },
    { key: 'lastSeen', label: 'plugin_activity.col_last_seen', value: (a) => a.lastSeenAt },
];

const sortKey = ref('requests');
const sortDesc = ref(true);

// Text starts A to Z, numbers and dates start with the highest.
function sortBy(column) {
    if (sortKey.value === column.key) {
        sortDesc.value = !sortDesc.value;
        return;
    }
    sortKey.value = column.key;
    sortDesc.value = column.key !== 'name' && column.key !== 'version';
}

function sortIcon(key) {
    if (sortKey.value !== key) return 'i-lucide-arrow-up-down';
    return sortDesc.value ? 'i-lucide-arrow-down' : 'i-lucide-arrow-up';
}

const sortedAccounts = computed(() => {
    const column = accountColumns.find((c) => c.key === sortKey.value);
    const direction = sortDesc.value ? -1 : 1;
    return [...props.report.accounts].sort((a, b) => {
        const x = column.value(a);
        const y = column.value(b);
        if (x === y) return (b.ok + b.failed) - (a.ok + a.failed);
        return (x < y ? -1 : 1) * direction;
    });
});

function selectPeriod(key) {
    router.get('/admin/plugin', { period: key }, {
        preserveScroll: true,
        replace: true,
        onError: (errors) => console.error(errors),
    });
}
</script>
