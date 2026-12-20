<template>
    <section
        class="winner-card relative overflow-hidden rounded-xl border border-primary/50 bg-linear-to-br from-primary/25 via-primary/10 to-primary/5 p-5 sm:p-6"
        :aria-label="eyebrow"
    >
        <u-icon
            name="i-lucide-trophy"
            class="pointer-events-none absolute -right-6 -bottom-8 size-44 rotate-12 text-primary/10"
            aria-hidden="true"
        />
        <u-icon name="i-lucide-sparkle" class="winner-sparkle pointer-events-none absolute top-4 left-[38%] size-3 text-primary" aria-hidden="true" />
        <u-icon name="i-lucide-sparkle" class="winner-sparkle pointer-events-none absolute bottom-5 left-[55%] hidden sm:block size-4 text-primary [animation-delay:0.8s]" aria-hidden="true" />
        <u-icon name="i-lucide-sparkle" class="winner-sparkle pointer-events-none absolute top-6 right-[18%] size-2.5 text-primary [animation-delay:1.6s]" aria-hidden="true" />

        <div class="relative flex flex-col items-center gap-5 text-center sm:flex-row sm:gap-6 sm:text-left">
            <div class="relative shrink-0 pt-4">
                <u-icon
                    name="i-lucide-crown"
                    class="absolute top-0 left-1/2 size-7 -translate-x-1/2 -rotate-6 text-primary drop-shadow"
                    aria-hidden="true"
                />
                <u-avatar
                    :src="winner.avatarUrl ?? undefined"
                    :alt="winner.label"
                    :icon="winner.anonymous ? 'i-lucide-user' : undefined"
                    size="3xl"
                    class="ring-4 ring-primary shadow-lg shadow-primary/30"
                />
            </div>

            <div class="min-w-0 flex-1">
                <p class="flex items-center justify-center gap-1.5 text-xs font-semibold uppercase tracking-[0.2em] text-primary sm:justify-start">
                    <u-icon name="i-lucide-trophy" class="size-4" />
                    {{ eyebrow }}
                </p>
                <h2 class="mt-1 text-2xl font-bold text-highlighted text-balance break-words sm:text-3xl">
                    {{ winner.label }}
                    <u-badge v-if="winner.mine" color="primary" variant="solid" size="sm" :label="$t('events.winner_you')" class="ml-1 align-middle" />
                </h2>
                <p v-if="subtitle" class="mt-1 text-sm text-muted">{{ subtitle }}</p>
            </div>

            <ol v-if="runnersUp.length" class="w-full space-y-1.5 sm:w-auto sm:min-w-48">
                <li
                    v-for="place in runnersUp"
                    :key="place.rank"
                    class="flex items-center gap-2 rounded-lg bg-default/60 px-3 py-1.5 text-sm"
                >
                    <span class="w-5 text-center" aria-hidden="true">{{ medal(place.rank) }}</span>
                    <span class="sr-only">{{ ordinal(place.rank) }}</span>
                    <u-avatar
                        :src="place.avatarUrl ?? undefined"
                        :alt="place.label"
                        :icon="place.anonymous ? 'i-lucide-user' : undefined"
                        size="xs"
                    />
                    <span class="truncate font-medium text-highlighted">{{ place.label }}</span>
                    <u-badge v-if="place.mine" color="primary" variant="subtle" size="sm" :label="$t('events.winner_you')" class="ml-auto shrink-0" />
                </li>
                <li v-if="more > 0" class="px-3 text-xs text-muted">{{ $t('events.winner_more_finished', { count: more }) }}</li>
            </ol>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';

const props = defineProps({
    // Podium rows in rank order: { rank, label, avatarUrl, anonymous, mine }.
    places: { type: Array, required: true },
    team: { type: Boolean, default: false },
    subtitle: { type: String, default: null },
});

const winner = computed(() => props.places[0]);
const runnersUp = computed(() => props.places.slice(1, 3));
const more = computed(() => Math.max(0, props.places.length - 3));

const eyebrow = computed(() => trans(props.team ? 'events.winner_eyebrow_team' : 'events.winner_eyebrow'));

function medal(rank) {
    return ['🥇', '🥈', '🥉'][rank - 1] ?? `${rank}.`;
}
</script>
