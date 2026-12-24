<template>
    <Head :title="$t('progress.title', { heading, event: event.title })">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <h1 class="text-3xl font-bold text-highlighted mb-8">{{ heading }}</h1>

                <u-card :ui="{ body: 'p-0 sm:p-0' }">
                    <p v-if="!rows.length" class="px-4 py-8 text-center text-sm text-muted">{{ $t('progress.nobody') }}</p>

                    <template v-else>
                        <div class="hidden lg:grid gap-4 px-4 py-2.5 border-b border-default text-xs font-semibold text-muted" :class="columns">
                            <span>{{ event.mode === 'TEAM' ? $t('progress.team') : $t('progress.player') }}</span>
                            <span>{{ $t('progress.tile') }}</span>
                            <span>{{ $t('progress.task') }}</span>
                            <span>{{ $t('progress.last_roll') }}</span>
                        </div>

                        <ul class="divide-y divide-default">
                            <li
                                v-for="row in rows"
                                :key="row.id"
                                class="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-3 px-4 py-3"
                                :class="columns"
                                data-progress-row
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <u-avatar :src="row.avatarUrl ?? undefined" :alt="nameOf(row)" size="sm" class="shrink-0" />
                                    <span class="min-w-0 font-medium line-clamp-2 break-words" :title="nameOf(row)">{{ nameOf(row) }}</span>
                                </div>

                                <div class="max-lg:text-right">
                                    <p class="text-sm tabular-nums whitespace-nowrap">
                                        <span class="lg:hidden text-muted">{{ $t('progress.tile') }}</span>
                                        {{ $t('progress.tile_of', { n: row.position + 1, total: tileCount }) }}
                                    </p>
                                    <u-progress :model-value="row.position" :max="tileCount - 1" size="xs" class="mt-1.5 max-lg:hidden" aria-hidden="true" />
                                </div>

                                <div class="flex items-center gap-3 min-w-0 max-lg:col-span-2">
                                    <template v-if="row.state === 'finished'">
                                        <u-icon name="i-lucide-flag" class="size-8 p-1.5 text-success shrink-0" />
                                        <span class="text-sm" :class="row.finishProvisional ? 'text-muted' : 'text-success'">
                                            {{ row.finishProvisional ? $t('board.finished_unsettled') : $t('board.finished_place', { place: ordinal(row.finishPlace) }) }}
                                        </span>
                                    </template>
                                    <template v-else>
                                        <img v-if="row.task?.iconUrl" :src="row.task.iconUrl" alt="" class="size-8 object-contain shrink-0" />
                                        <u-icon v-else :name="row.task ? 'i-lucide-scroll-text' : 'i-lucide-dice-5'" class="size-8 p-1 text-muted shrink-0" />

                                        <div class="min-w-0 flex-1 text-sm">
                                            <p class="line-clamp-2" :class="row.task ? '' : 'text-muted'">
                                                {{ row.task?.title ?? $t('progress.no_task') }}
                                                <span v-if="row.task?.minQuantity > 1" class="text-muted tabular-nums">{{ $t('common.min_quantity_badge', { n: row.task.minQuantity }) }}</span>
                                            </p>
                                            <div v-if="row.state === 'task' && row.task.requiredCount > 1" class="flex items-center gap-2 mt-1">
                                                <u-progress :model-value="row.task.done" :max="row.task.requiredCount" size="sm" class="max-w-32" aria-hidden="true" />
                                                <span class="text-xs text-muted tabular-nums whitespace-nowrap">{{ $t('common.progress_badge', { done: row.task.done, total: row.task.requiredCount }) }}</span>
                                            </div>
                                            <!-- The review button in this row already says it. -->
                                            <p v-else-if="row.state !== 'pending' || !claimsOf(row).length" class="text-xs mt-0.5" :class="STATE_CLASS[row.state]">{{ $t(`progress.state_${row.state}`) }}</p>
                                        </div>
                                    </template>
                                </div>

                                <div class="text-sm min-w-0">
                                    <template v-if="row.lastRoll">
                                        <p>
                                            {{ $t('progress.rolled', { n: row.lastRoll.rolled }) }}<template v-if="row.lastRoll.jump">,
                                                <span :class="row.lastRoll.jump === 'snake' ? 'text-error' : 'text-success'">{{ $t(`progress.jump_${row.lastRoll.jump}`) }}</span>
                                            </template>
                                        </p>
                                        <p class="text-xs text-muted truncate">
                                            <client-only>
                                                <time :datetime="row.lastRoll.at" :title="new Date(row.lastRoll.at).toLocaleString('en-GB')">{{ relativeTime(row.lastRoll.at) }}</time>
                                            </client-only>
                                            {{ row.lastRoll.by ? $t('progress.rolled_by', { name: row.lastRoll.by }) : '' }}
                                        </p>
                                    </template>
                                    <p v-else class="text-muted">{{ $t('progress.no_roll') }}</p>
                                </div>

                                <div class="flex items-center justify-end gap-2">
                                    <u-button
                                        v-if="claimsOf(row).length"
                                        color="warning"
                                        size="sm"
                                        icon="i-lucide-gavel"
                                        class="max-sm:min-h-11"
                                        :label="claimsOf(row).length > 1 ? `${$t('board.review_bar_open_short')} (${claimsOf(row).length})` : $t('board.review_bar_open_short')"
                                        :aria-label="$t('progress.review_aria', { name: nameOf(row) })"
                                        @click="review(row)"
                                    />
                                    <u-button
                                        v-if="row.lastRoll"
                                        :href="`/events/${event.id}?route=${row.id}`"
                                        color="neutral"
                                        variant="outline"
                                        size="sm"
                                        icon="i-lucide-route"
                                        class="max-sm:min-h-11"
                                        :label="$t('progress.route')"
                                        :aria-label="$t('progress.route_aria', { name: nameOf(row) })"
                                    />
                                </div>
                            </li>
                        </ul>
                    </template>
                </u-card>
            </u-container>
        </u-page>
    </u-main>

    <client-only>
        <tile-review-modal v-model:open="reviewOpen" :event-id="event.id" :claims="reviewClaims" />
    </client-only>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClientOnly from '@/Components/ClientOnly.vue';
import TileReviewModal from '@/Components/TileReviewModal.vue';
import { useEventStream } from '@/Composables/useEventStream';
import { ordinal, relativeTime } from '@/Support/board';

const props = defineProps({
    event: { type: Object, required: true },
    tileCount: { type: Number, required: true },
    // In leaderboard order, teams that have not started last. See BoardProgressService.
    rows: { type: Array, default: () => [] },
    pending: { type: Array, default: () => [] },
});

const heading = computed(() => trans(props.event.mode === 'TEAM' ? 'progress.heading_team' : 'progress.heading_solo'));

const columns = 'lg:grid-cols-[minmax(0,1.2fr)_7rem_minmax(0,2fr)_minmax(0,1.2fr)_13rem]';

const STATE_CLASS = {
    task: 'text-muted',
    pending: 'text-warning',
    rejected: 'text-error',
    ready: 'text-success',
    limit: 'text-muted',
};

const nameOf = (row) => row.name ?? trans('common.deleted_user');
const claimsOf = (row) => props.pending.filter((claim) => claim.playerBoardId === row.id);

const reviewing = ref(null);
const reviewOpen = ref(false);
const reviewClaims = computed(() => (reviewing.value ? claimsOf(reviewing.value) : []));

function review(row) {
    reviewing.value = row;
    reviewOpen.value = true;
}

watch(() => reviewClaims.value.length, (count) => {
    if (!count) reviewOpen.value = false;
});

// The channel is public and carries no claims or kill counts, so it only says
// when to ask again. Its first message is the state this page was rendered with.
let primed = false;

useEventStream({
    url: () => `/events/${props.event.id}/stream`,
    event: 'players',
    onMessage: () => {
        if (primed) router.reload({ only: ['rows', 'pending'] });
        primed = true;
    },
});

const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: props.event.title, href: `/events/${props.event.id}` },
    { label: heading.value },
]);
</script>
