<template>
    <section
        class="winner-card relative overflow-hidden rounded-xl border border-(--ui-color-primary-400) bg-linear-to-b from-(--ui-color-primary-100) via-(--ui-color-primary-50) to-default px-3 pt-5 shadow-md shadow-primary/15 sm:px-6 sm:pt-6 dark:border-primary/50 dark:from-primary/25 dark:via-primary/10 dark:to-primary/5 dark:shadow-none"
        :aria-label="eyebrow"
    >
        <svg
            v-for="(sparkle, index) in SPARKLES"
            :key="index"
            viewBox="0 0 24 24"
            class="winner-sparkle pointer-events-none absolute text-(--ui-color-primary-700) dark:text-primary"
            :class="[sparkle.desktopOnly ? 'hidden sm:block' : '', parseFloat(sparkle.left) < 25 ? 'lg:hidden' : '']"
            :style="{ top: sparkle.top, left: sparkle.left, width: sparkle.size, height: sparkle.size, animationDelay: sparkle.delay, animationDuration: sparkle.duration }"
            aria-hidden="true"
        >
            <path fill="currentColor" :d="SPARKLE" />
        </svg>

        <div class="relative lg:flex lg:items-end lg:gap-10">
        <div class="relative text-center lg:w-72 lg:shrink-0 lg:self-center lg:pb-6 lg:text-left">
            <p class="text-xs font-semibold uppercase tracking-[0.2em] text-primary">{{ eyebrow }}</p>
            <p v-if="finishedAt || note" class="mx-auto mt-1 max-w-xl text-balance text-sm text-toned lg:mx-0 lg:mt-2 lg:text-base">
                <template v-if="finishedAt">{{ $t('events.winner_finished') }} <event-time :at="finishedAt" />. </template>{{ note }}
            </p>
        </div>

        <ol class="relative mx-auto mt-4 flex max-w-2xl items-end justify-center gap-2 sm:gap-4 lg:mt-0 lg:max-w-none lg:flex-1">
            <template v-for="(place, slot) in podium" :key="slot">
                <li v-if="!place" class="max-w-44 flex-1 lg:max-w-60" aria-hidden="true" />
                <li
                    v-else
                    class="flex min-w-0 flex-1 flex-col items-center text-center"
                    :class="place.rank === 1 ? 'max-w-56 lg:max-w-72' : 'max-w-44 lg:max-w-60'"
                >
                    <span class="sr-only">{{ ordinal(place.rank) }}</span>

                    <div class="relative" :class="place.rank === 1 ? 'pt-6' : ''">
                        <svg
                            v-if="place.rank === 1"
                            viewBox="0 0 64 44"
                            class="absolute top-0 left-[40%] z-10 w-11 -translate-x-1/2 -rotate-12 drop-shadow-[0_2px_3px_rgb(0_0_0/0.45)] sm:w-12"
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
                            :src="place.avatarUrl ?? undefined"
                            :alt="place.label"
                            :icon="place.anonymous ? 'i-lucide-user' : undefined"
                            :size="place.rank === 1 ? '3xl' : 'xl'"
                            :class="STYLE[place.rank].ring"
                        />
                    </div>

                    <p
                        class="mt-2 w-full truncate px-1 font-bold text-highlighted"
                        :class="place.rank === 1 ? 'osrs-font text-lg font-black sm:text-2xl' : 'text-sm sm:text-base'"
                        :title="place.label"
                    >{{ place.label }}</p>
                    <u-badge v-if="place.mine" color="primary" :variant="place.rank === 1 ? 'solid' : 'subtle'" size="sm" :label="$t('events.winner_you')" class="mt-0.5" />

                    <div
                        class="mt-2 flex w-full items-start justify-center rounded-t-lg pt-1.5 shadow-inner"
                        :class="[STYLE[place.rank].block, STYLE[place.rank].height]"
                        aria-hidden="true"
                    >
                        <span class="osrs-font text-xl leading-none font-black sm:text-2xl lg:text-xl" :class="STYLE[place.rank].digit">{{ place.rank }}</span>
                    </div>
                </li>
            </template>
        </ol>
        </div>
    </section>
</template>

<script setup>
import { computed, useId } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';
import EventTime from '@/Components/EventTime.vue';

const props = defineProps({
    // Podium rows in rank order: { rank, label, avatarUrl, anonymous, mine }.
    places: { type: Array, required: true },
    team: { type: Boolean, default: false },
    finishedAt: { type: String, default: null },
    note: { type: String, default: null },
});

const SPARKLE = 'M12 0c.6 5.6 6.4 11.4 12 12-5.6.6-11.4 6.4-12 12-.6-5.6-6.4-11.4-12-12C5.6 11.4 11.4 5.6 12 0Z';

const SPARKLES = [
    { top: '45%', left: '30%', size: '14px', delay: '0s', duration: '3.2s' },
    { top: '62%', left: '12%', size: '10px', delay: '1.1s', duration: '3.6s', desktopOnly: true },
    { top: '42%', left: '66%', size: '18px', delay: '0.5s', duration: '4s' },
    { top: '58%', left: '82%', size: '12px', delay: '2s', duration: '3.4s', desktopOnly: true },
    { top: '12%', left: '88%', size: '11px', delay: '1.6s', duration: '3.8s', desktopOnly: true },
    { top: '14%', left: '8%', size: '9px', delay: '2.6s', duration: '3.3s', desktopOnly: true },
    { top: '52%', left: '8%', size: '10px', delay: '1.9s', duration: '3.5s' },
    { top: '50%', left: '90%', size: '9px', delay: '0.9s', duration: '3.1s' },
];

const STYLE = {
    1: {
        ring: 'ring-4 ring-primary shadow-lg shadow-primary/40',
        block: 'bg-linear-to-b from-(--ui-color-primary-300) to-(--ui-color-primary-600)',
        height: 'h-20 sm:h-24 lg:h-16',
        digit: 'text-(--ui-color-primary-950)/70',
    },
    2: {
        ring: 'ring-3 ring-zinc-300',
        block: 'bg-linear-to-b from-zinc-200 to-zinc-400 dark:from-zinc-300 dark:to-zinc-500',
        height: 'h-14 sm:h-16 lg:h-12',
        digit: 'text-zinc-700/70',
    },
    3: {
        ring: 'ring-3 ring-amber-700',
        block: 'bg-linear-to-b from-amber-600 to-amber-800',
        height: 'h-10 sm:h-12 lg:h-9',
        digit: 'text-amber-950/60',
    },
};

const goldId = `winner-gold-${useId()}`;

// Second, first, third, with an empty slot for a missing place so the winner stays centred.
const podium = computed(() => [props.places[1] ?? null, props.places[0], props.places[2] ?? null]);

const eyebrow = computed(() => trans(props.team ? 'events.winner_eyebrow_team' : 'events.winner_eyebrow'));
</script>
