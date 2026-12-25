<template>
    <section
        class="winner-card relative overflow-hidden select-none border-[3px] border-stone-950 bg-stone-800 p-1.5 shadow-lg shadow-black/30 ring-2 ring-inset ring-stone-600 dark:bg-stone-900"
        :aria-label="eyebrow"
    >
        <div class="relative border-2 border-stone-950 bg-[repeating-linear-gradient(45deg,rgb(255_255_255/0.025)_0_6px,transparent_6px_12px)] px-4 py-4 shadow-[inset_0_0_0_1px_rgb(120_113_108/0.5)] sm:px-5">
            <svg
                v-for="(sparkle, index) in SPARKLES"
                :key="index"
                viewBox="0 0 24 24"
                class="winner-sparkle pointer-events-none absolute text-primary"
                :class="sparkle.desktopOnly ? 'hidden sm:block' : ''"
                :style="{ top: sparkle.top, left: sparkle.left, width: sparkle.size, height: sparkle.size, animationDelay: sparkle.delay, animationDuration: sparkle.duration }"
                aria-hidden="true"
            >
                <path fill="currentColor" :d="SPARKLE" />
            </svg>

            <client-only>
                <u-dropdown-menu :items="shareItems" :content="{ align: 'end' }" :ui="{ content: 'w-52' }">
                    <u-button
                        color="neutral"
                        variant="ghost"
                        size="sm"
                        icon="i-lucide-share-2"
                        :loading="rendering"
                        :label="$t('events.winner_share')"
                        class="absolute top-1 right-1 z-10 text-stone-200 hover:bg-white/10 hover:text-white"
                    />
                </u-dropdown-menu>
            </client-only>

            <div class="relative flex flex-col items-center gap-4 text-center sm:flex-row sm:items-center sm:gap-5 sm:text-left">
                <div class="winner-slot grid size-24 shrink-0 place-items-center border-2 border-stone-950 bg-stone-950/60 shadow-[inset_0_0_0_2px_rgb(120_113_108/0.6)]">
                    <u-avatar
                        :src="winner.avatarUrl ?? undefined"
                        :alt="winner.label"
                        :icon="winner.anonymous ? 'i-lucide-user' : undefined"
                        size="3xl"
                        class="ring-2 ring-primary"
                    />
                </div>

                <div class="min-w-0 flex-1" :class="replayable || summarised ? '' : 'sm:pr-24'">
                    <p class="osrs-game-font text-primary [text-shadow:2px_2px_0_#000]">{{ $t('events.winner_congrats') }}</p>
                    <h2 class="mt-1.5 text-2xl font-black! text-white text-balance break-words [text-shadow:2px_2px_0_#000] sm:text-3xl">
                        {{ winner.label }}
                        <u-badge v-if="winner.mine" color="primary" variant="solid" size="sm" :label="$t('events.winner_you')" class="ml-1 align-middle [text-shadow:none]" />
                    </h2>
                    <p class="mt-1 text-balance text-sm text-stone-300">
                        {{ eyebrow }}<template v-if="finishedAt"> · <span class="whitespace-nowrap">{{ $t('events.winner_finished') }} <event-time :at="finishedAt" /></span></template><template v-if="note"> · {{ note }}</template>
                    </p>

                    <dl v-if="score.length" class="mt-3 flex flex-wrap justify-center gap-x-8 gap-y-2 sm:justify-start" data-winner-score>
                        <div v-for="row in score" :key="row.label" class="flex flex-row-reverse items-baseline gap-2">
                            <dt class="text-sm" :class="row.decided ? 'text-white' : 'text-stone-400'">{{ row.label }}</dt>
                            <dd class="osrs-game-font whitespace-nowrap [text-shadow:2px_2px_0_#000]" :class="row.decided ? 'text-primary' : 'text-stone-400'">{{ row.score[0] }} - {{ row.score[1] }}</dd>
                        </div>
                    </dl>

                    <ol v-if="runnersUp.length" class="mt-3 flex flex-col items-center gap-2 sm:flex-row sm:flex-wrap sm:gap-y-2 [&>li]:w-56 sm:[&>li]:w-auto">
                        <li v-for="place in runnersUp" :key="place.rank" class="flex min-w-0 items-center gap-2 sm:px-4 sm:first:pl-0 sm:[&:not(:first-child)]:border-l sm:[&:not(:first-child)]:border-stone-600/60">
                            <span class="osrs-game-font min-w-11 translate-y-0.5 text-primary [text-shadow:2px_2px_0_#000]">{{ ordinal(place.rank) }}</span>
                            <u-avatar
                                :src="place.avatarUrl ?? undefined"
                                :alt="place.label"
                                :icon="place.anonymous ? 'i-lucide-user' : undefined"
                                size="sm"
                                class="ring-2"
                                :class="{ 2: 'ring-zinc-300', 3: 'ring-amber-700' }[place.rank] ?? 'ring-stone-500'"
                            />
                            <span class="truncate font-semibold text-white">{{ place.label }}</span>
                            <u-badge v-if="place.mine" color="primary" variant="subtle" size="sm" :label="$t('events.winner_you')" />
                        </li>
                    </ol>
                </div>

                <div v-if="replayable || summarised" class="relative z-10 flex w-full flex-col gap-2 sm:w-auto sm:shrink-0 sm:self-end">
                    <u-button v-if="replayable" color="primary" size="lg" icon="i-lucide-play" :label="$t('events.replay_watch')" class="justify-center" @click="$emit('replay')" />
                    <u-button
                        v-if="summarised"
                        color="neutral"
                        variant="outline"
                        size="lg"
                        icon="i-lucide-scroll-text"
                        :label="$t('events.summary_title')"
                        :loading="summaryLoading"
                        class="justify-center bg-stone-900/60 text-stone-100 ring-stone-500 hover:bg-stone-700"
                        @click="$emit('summary')"
                    />
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { ordinal } from '@/Support/board';
import ClientOnly from '@/Components/ClientOnly.vue';
import EventTime from '@/Components/EventTime.vue';

const props = defineProps({
    // Podium rows in rank order: { rank, label, avatarUrl, anonymous, mine }.
    places: { type: Array, required: true },
    team: { type: Boolean, default: false },
    eventTitle: { type: String, required: true },
    finishedAt: { type: String, default: null },
    note: { type: String, default: null },
    // `[{ label, score: [winner, other], decided }]` for a win on numbers.
    score: { type: Array, default: () => [] },
    replayable: { type: Boolean, default: false },
    summarised: { type: Boolean, default: false },
    summaryLoading: { type: Boolean, default: false },
    // Fetches the summary, so the shared image can name the MVP.
    loadSummary: { type: Function, default: null },
});

defineEmits(['replay', 'summary']);

const SPARKLE = 'M12 0c.6 5.6 6.4 11.4 12 12-5.6.6-11.4 6.4-12 12-.6-5.6-6.4-11.4-12-12C5.6 11.4 11.4 5.6 12 0Z';

const SPARKLES = [
    { top: '18%', left: '42%', size: '14px', delay: '0s', duration: '3.2s' },
    { top: '62%', left: '56%', size: '10px', delay: '1.1s', duration: '3.6s', desktopOnly: true },
    { top: '24%', left: '70%', size: '16px', delay: '0.5s', duration: '4s', desktopOnly: true },
    { top: '68%', left: '82%', size: '12px', delay: '2s', duration: '3.4s' },
    { top: '10%', left: '6%', size: '10px', delay: '1.6s', duration: '3.8s' },
];

const winner = computed(() => props.places[0]);
// Second and third, and your own place when it is further down.
const runnersUp = computed(() => props.places.filter((place, index) => index > 0 && (index < 3 || place.mine)));
const eyebrow = computed(() => trans(props.team ? 'events.winner_eyebrow_team' : 'events.winner_eyebrow'));

// Nuxt UI's toast barrel crashes SSR when imported at the top (docs/ssr-gotchas.md).
let toast;
const canShareFiles = ref(false);
const canCopy = ref(false);
onMounted(async () => {
    const { useToast } = await import('@nuxt/ui/composables/useToast');
    toast = useToast();
    canCopy.value = typeof ClipboardItem === 'function' && typeof navigator.clipboard?.write === 'function';
    try {
        canShareFiles.value = typeof navigator.canShare === 'function'
            && navigator.canShare({ files: [new File([''], 'x.png', { type: 'image/png' })] });
    } catch (error) {
        console.error(error);
    }
});

const rendering = ref(false);

async function image() {
    rendering.value = true;
    try {
        const [{ renderWinnerImage }, summary] = await Promise.all([import('@/Support/winnerImage'), props.summarised ? props.loadSummary?.() : null]);
        const mvp = props.team && summary?.mvps.length === 1 ? summary.mvps[0] : null;

        return await renderWinnerImage({ eventTitle: props.eventTitle, places: props.places, finishedAt: props.finishedAt, team: props.team, mvp });
    } finally {
        rendering.value = false;
    }
}

function fileName() {
    const slug = props.eventTitle.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'event';

    return `${slug}-result.png`;
}

function failed(error) {
    console.error(error);
    toast?.add({ id: 'winner-share-error', title: trans('events.winner_share_failed'), color: 'error' });
}

async function download() {
    try {
        const url = URL.createObjectURL(await image());
        const link = document.createElement('a');
        link.href = url;
        link.download = fileName();
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 10_000);
    } catch (error) {
        failed(error);
    }
}

async function copy() {
    try {
        // A promise inside the item keeps Safari's user-gesture window open while the image draws.
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': image() })]);
        toast?.add({ id: 'winner-share-copied', title: trans('events.winner_share_copied'), color: 'success' });
    } catch (error) {
        failed(error);
    }
}

async function shareNative() {
    try {
        const file = new File([await image()], fileName(), { type: 'image/png' });
        await navigator.share({ files: [file], title: props.eventTitle });
    } catch (error) {
        if (error?.name !== 'AbortError') failed(error);
    }
}

const shareItems = computed(() => [[
    ...(canShareFiles.value ? [{ label: trans('events.winner_share_native'), icon: 'i-lucide-share-2', onSelect: shareNative }] : []),
    ...(canCopy.value ? [{ label: trans('events.winner_share_copy'), icon: 'i-lucide-copy', onSelect: copy }] : []),
    { label: trans('events.winner_share_download'), icon: 'i-lucide-download', onSelect: download },
]]);
</script>
