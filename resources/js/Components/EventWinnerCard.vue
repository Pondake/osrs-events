<template>
    <section
        class="winner-card relative overflow-hidden rounded-xl border-2 border-(--ui-color-primary-400) bg-linear-to-br from-(--ui-color-primary-300) via-(--ui-color-primary-200) to-(--ui-color-primary-100) p-5 shadow-lg shadow-primary/20 sm:p-6 dark:border dark:border-primary/50 dark:from-primary/25 dark:via-primary/10 dark:to-primary/5 dark:shadow-none"
        :aria-label="eyebrow"
    >
        <svg
            viewBox="0 0 64 64"
            class="pointer-events-none absolute -right-4 -bottom-6 size-48 rotate-12 text-(--ui-color-primary-700) opacity-[0.12] dark:text-primary dark:opacity-[0.08]"
            aria-hidden="true"
        >
            <path fill="currentColor" fill-rule="evenodd" :d="TROPHY" />
        </svg>

        <svg
            v-for="(sparkle, index) in SPARKLES"
            :key="index"
            viewBox="0 0 24 24"
            class="winner-sparkle pointer-events-none absolute text-(--ui-color-primary-700) dark:text-primary"
            :class="sparkle.desktopOnly ? 'hidden sm:block' : ''"
            :style="{ top: sparkle.top, left: sparkle.left, width: sparkle.size, height: sparkle.size, animationDelay: sparkle.delay, animationDuration: sparkle.duration }"
            aria-hidden="true"
        >
            <path fill="currentColor" :d="SPARKLE" />
        </svg>

        <div class="relative flex flex-col items-center gap-5 text-center sm:flex-row sm:gap-6 sm:text-left">
            <div class="relative shrink-0 pt-5">
                <svg
                    viewBox="0 0 64 44"
                    class="absolute top-0 left-[40%] z-10 w-11 -translate-x-1/2 -rotate-12 drop-shadow-[0_2px_3px_rgb(0_0_0/0.45)]"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient :id="goldId" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" style="stop-color: var(--ui-color-primary-200)" />
                            <stop offset="0.55" style="stop-color: var(--ui-color-primary-400)" />
                            <stop offset="1" style="stop-color: var(--ui-color-primary-700)" />
                        </linearGradient>
                    </defs>
                    <path :fill="`url(#${goldId})`" d="M8 40 4 12l14 12L32 4l14 20 14-12-4 28Z" />
                    <rect x="7" y="34" width="50" height="7" rx="2" :fill="`url(#${goldId})`" />
                    <path d="M10 30 7.5 17l9 8" fill="none" stroke="white" stroke-opacity="0.45" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                    <circle cx="4" cy="12" r="3.5" :fill="`url(#${goldId})`" />
                    <circle cx="32" cy="4" r="3.5" :fill="`url(#${goldId})`" />
                    <circle cx="60" cy="12" r="3.5" :fill="`url(#${goldId})`" />
                    <circle cx="32" cy="37.5" r="2.4" fill="#dc2626" />
                    <circle cx="20" cy="37.5" r="1.8" fill="#2563eb" />
                    <circle cx="44" cy="37.5" r="1.8" fill="#16a34a" />
                </svg>
                <u-avatar
                    :src="winner.avatarUrl ?? undefined"
                    :alt="winner.label"
                    :icon="winner.anonymous ? 'i-lucide-user' : undefined"
                    size="3xl"
                    class="ring-4 ring-primary shadow-lg shadow-primary/30"
                />
            </div>

            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-primary">{{ eyebrow }}</p>
                <h2 class="mt-1 text-2xl font-black! text-highlighted text-balance break-words sm:text-3xl">
                    {{ winner.label }}
                    <u-badge v-if="winner.mine" color="primary" variant="solid" size="sm" :label="$t('events.winner_you')" class="ml-1 align-middle" />
                </h2>
                <p v-if="subtitle" class="mt-1 text-sm text-toned">{{ subtitle }}</p>
            </div>

            <ol v-if="runnersUp.length" class="grid w-full gap-2 sm:w-auto sm:grid-cols-[repeat(var(--places),minmax(0,13rem))] sm:gap-3" :style="{ '--places': runnersUp.length }">
                <li
                    v-for="place in runnersUp"
                    :key="place.rank"
                    class="relative flex items-center gap-3 rounded-xl border border-default/60 bg-default/70 px-3 py-2.5 text-left shadow-sm sm:flex-col sm:gap-2 sm:px-4 sm:py-4 sm:text-center"
                >
                    <div class="relative shrink-0">
                        <u-avatar
                            :src="place.avatarUrl ?? undefined"
                            :alt="place.label"
                            :icon="place.anonymous ? 'i-lucide-user' : undefined"
                            size="lg"
                            class="ring-2"
                            :class="place.rank === 2 ? 'ring-zinc-300' : 'ring-amber-700'"
                        />
                        <span class="absolute -right-3.5 -bottom-1.5 text-2xl leading-none drop-shadow" aria-hidden="true">{{ medal(place.rank) }}</span>
                    </div>
                    <div class="min-w-0 flex-1 sm:w-full">
                        <p class="text-[11px] font-semibold uppercase tracking-widest text-muted">{{ $t('events.winner_place', { place: ordinal(place.rank) }) }}</p>
                        <p class="truncate text-base font-bold text-highlighted">{{ place.label }}</p>
                    </div>
                    <u-badge v-if="place.mine" color="primary" variant="subtle" size="sm" :label="$t('events.winner_you')" class="shrink-0 sm:absolute sm:top-2 sm:right-2" />
                </li>
                <li v-if="more > 0" class="text-xs text-toned sm:col-span-full sm:text-center">{{ $t('events.winner_more_finished', { count: more }) }}</li>
            </ol>
        </div>
    </section>
</template>

<script setup>
import { computed, useId } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';

const props = defineProps({
    // Podium rows in rank order: { rank, label, avatarUrl, anonymous, mine }.
    places: { type: Array, required: true },
    team: { type: Boolean, default: false },
    subtitle: { type: String, default: null },
});

// One filled outline, so a translucent trophy never shows its parts overlapping.
const TROPHY = 'M18 6h28v4h8a2 2 0 0 1 2 2v4c0 7-5 12.5-11.6 13.4A14 14 0 0 1 35 36.6V44h5a2 2 0 0 1 2 2v4h4a2 2 0 0 1 2 2v4H16v-4a2 2 0 0 1 2-2h4v-4a2 2 0 0 1 2-2h5v-7.4A14 14 0 0 1 21.6 29.4C15 28.5 10 23 10 16v-4a2 2 0 0 1 2-2h6Zm0 8h-4v2c0 4.4 2.8 8 6.5 9.2A14 14 0 0 1 18 18Zm28 0v4a14 14 0 0 1-2.5 7.2C47.2 24 50 20.4 50 16v-2Z';
const SPARKLE = 'M12 0c.6 5.6 6.4 11.4 12 12-5.6.6-11.4 6.4-12 12-.6-5.6-6.4-11.4-12-12C5.6 11.4 11.4 5.6 12 0Z';

const SPARKLES = [
    { top: '14%', left: '30%', size: '14px', delay: '0s', duration: '3.2s' },
    { top: '62%', left: '42%', size: '10px', delay: '1.1s', duration: '3.6s', desktopOnly: true },
    { top: '20%', left: '58%', size: '18px', delay: '0.5s', duration: '4s' },
    { top: '70%', left: '68%', size: '12px', delay: '2s', duration: '3.4s', desktopOnly: true },
    { top: '10%', left: '80%', size: '11px', delay: '1.6s', duration: '3.8s' },
    { top: '12%', left: '2%', size: '9px', delay: '2.6s', duration: '3.3s' },
];

const goldId = `winner-gold-${useId()}`;

const winner = computed(() => props.places[0]);
const runnersUp = computed(() => props.places.slice(1, 3));
const more = computed(() => Math.max(0, props.places.length - 3));

const eyebrow = computed(() => trans(props.team ? 'events.winner_eyebrow_team' : 'events.winner_eyebrow'));

function medal(rank) {
    return ['🥇', '🥈', '🥉'][rank - 1] ?? `${rank}.`;
}
</script>
