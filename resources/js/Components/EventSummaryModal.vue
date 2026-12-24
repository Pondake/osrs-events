<template>
    <u-modal v-model:open="isOpen" :title="$t('events.summary_title')" :ui="{ content: summary.team ? 'max-w-4xl' : 'max-w-xl' }">
        <template #body>
            <p v-if="!summary.tiles" class="text-sm text-muted">{{ $t('events.summary_empty') }}</p>

            <div v-else class="flex flex-col gap-6">
                <ul v-if="summary.mvps.length" class="flex flex-wrap gap-x-10 gap-y-4">
                    <li v-for="mvp in summary.mvps" :key="mvp.name" class="flex min-w-0 items-center gap-4">
                        <div class="grid size-16 shrink-0 place-items-center border-2 border-stone-950 bg-stone-800 shadow-[inset_0_0_0_2px_rgb(120_113_108/0.6)] dark:bg-stone-950/60">
                            <u-avatar :src="mvp.avatarUrl ?? undefined" :alt="mvp.name" size="xl" class="ring-2 ring-primary" />
                        </div>
                        <div class="min-w-0">
                            <p class="osrs-game-font text-amber-700 dark:text-primary">{{ $t('events.summary_mvp') }}</p>
                            <p class="mt-1 text-xl font-bold text-highlighted break-words">{{ mvp.name }}</p>
                            <p class="text-sm text-muted">{{ mvp.team ? $t('events.summary_tiles_for', { tiles: tiles(mvp.tiles), team: mvp.team }) : tiles(mvp.tiles) }}</p>
                        </div>
                    </li>
                </ul>

                <div v-if="summary.team" class="grid gap-x-8 gap-y-6 sm:grid-cols-2" :class="summary.competitors.length > 2 ? 'lg:grid-cols-3' : ''">
                    <section v-for="(team, index) in summary.competitors" :key="index" class="min-w-0">
                        <div class="flex items-baseline justify-between gap-2">
                            <h3 class="truncate text-base font-semibold text-highlighted" :title="nameOf(team)">{{ nameOf(team) }}</h3>
                            <span class="shrink-0 text-sm tabular-nums text-muted">{{ tiles(team.tiles) }}</span>
                        </div>
                        <ul v-if="team.members.length" class="mt-3 flex flex-col gap-2.5">
                            <li v-for="(member, at) in team.members" :key="at" class="text-sm">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate">{{ member.name }}</span>
                                    <span class="tabular-nums text-highlighted">{{ member.tiles }}</span>
                                </div>
                                <div class="mt-1 h-1.5 bg-accented" aria-hidden="true">
                                    <div class="h-full" :style="{ width: share(member.tiles), background: colour(team, index) }" />
                                </div>
                            </li>
                        </ul>
                        <p v-if="team.stats" class="mt-3 text-xs text-muted">{{ statLine(team.stats) }}</p>
                    </section>
                </div>

                <ol v-else class="flex flex-col gap-3">
                    <li v-for="(player, index) in summary.competitors" :key="index" class="text-sm">
                        <div class="flex justify-between gap-2">
                            <span class="truncate font-medium text-highlighted">{{ nameOf(player) }}</span>
                            <span class="shrink-0 tabular-nums">{{ tiles(player.tiles) }}</span>
                        </div>
                        <div class="mt-1 h-1.5 bg-accented" aria-hidden="true">
                            <div class="h-full" :style="{ width: share(player.tiles), background: colour(player, index) }" />
                        </div>
                        <p v-if="player.stats" class="mt-1 text-xs text-muted">{{ statLine(player.stats) }}</p>
                    </li>
                </ol>

                <ul v-if="summary.busiestDay || summary.mostLost || !summary.complete" class="flex flex-col gap-1.5 border-t border-default pt-4 text-sm">
                    <li v-if="summary.busiestDay"><span class="text-muted">{{ $t('events.summary_busiest_day') }}</span> {{ day }}, {{ tiles(summary.busiestDay.tiles) }}</li>
                    <li v-if="summary.mostLost"><span class="text-muted">{{ $t('events.summary_most_lost') }}</span> {{ summary.mostLost.name }}, {{ tiles(summary.mostLost.tiles) }}</li>
                    <li v-if="!summary.complete" class="text-muted">{{ $t('events.summary_incomplete') }}</li>
                </ul>
            </div>
        </template>
    </u-modal>
</template>

<script setup>
import { computed } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { trailColor } from '@/Support/trailColors';

const props = defineProps({
    // See EventSummaryService::for().
    summary: { type: Object, required: true },
    // The colour a competitor has in the replay, by id.
    colorOf: { type: Function, default: null },
});

const isOpen = defineModel('open', { type: Boolean, default: false });

const most = computed(() => Math.max(1, ...props.summary.competitors.flatMap((row) => (row.members.length ? row.members : [row]).map((entry) => entry.tiles))));
const share = (count) => `${(count / most.value) * 100}%`;
const colour = (row, index) => props.colorOf?.(row.id) ?? trailColor(index);
const nameOf = (row) => row.name ?? trans('events.anonymous_player');
const tiles = (count) => transChoice('events.summary_tiles', count, { count });
const statLine = (stats) => Object.entries(stats).map(([key, count]) => transChoice(`events.summary_${key}`, count, { count })).join(', ');
const day = computed(() => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(new Date(props.summary.busiestDay.date)));
</script>
