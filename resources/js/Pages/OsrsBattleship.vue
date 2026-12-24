<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-battleship"
        beta
        :title="$t('landing.battleship.title')"
        :description="$t('landing.battleship.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
        media-class="max-w-md"
    >
        <template #cta><guide-cta type="BATTLESHIP" /></template>

        <template #media>
            <div class="relative">
                <div role="img" :aria-label="$t('landing.battleship.demo_alt')">
                    <sea-demo :key="String(still)" :still="still" :paused="paused" inert />
                </div>
                <button
                    v-if="!still"
                    type="button"
                    :aria-label="$t(paused ? 'landing.battleship.demo_play' : 'landing.battleship.demo_pause')"
                    class="absolute bottom-2 left-2 z-30 flex size-11 items-center justify-center rounded-full bg-black/60 text-white cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                    @click="paused = !paused"
                >
                    <u-icon :name="paused ? 'i-lucide-play' : 'i-lucide-pause'" class="size-5" />
                </button>
            </div>
        </template>

        <section id="how-it-works">
            <h2 :class="prose.title">{{ $t('landing.battleship.how_title') }}</h2>

            <guide-steps class="mt-10" :title="$t('landing.battleship.host_title')" :subtitle="$t('landing.battleship.host_subtitle')" :steps="hostSteps">
                <template #media>
                    <div role="img" :aria-label="$t('landing.battleship.host_media_alt')">
                        <battle-sea :size="8" :squares="TASKS" editing inert />
                    </div>
                </template>
            </guide-steps>

            <guide-steps class="mt-16" :title="$t('landing.battleship.player_title')" :subtitle="$t('landing.battleship.player_subtitle')" :steps="playerSteps">
                <template #media>
                    <div role="img" :aria-label="$t('landing.battleship.player_media_alt')">
                        <battle-sea :size="8" :ships="FLEET" :shots="INCOMING" />
                    </div>
                </template>
            </guide-steps>
        </section>

        <section-divider />

        <div :class="prose.pair">
            <section id="why" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.battleship.why_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.battleship.why_body') }}</p>
            </section>

            <section id="deciding" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.battleship.modes_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.battleship.modes_subtitle') }}</p>

                <guide-rows class="mt-8" :items="modes">
                    <template #visual="{ index }">
                        <battle-sea :size="4" v-bind="ENDINGS[index]" class="w-24! sm:w-28!" />
                    </template>
                </guide-rows>
            </section>
        </div>

        <section id="fleet" class="grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
            <div class="lg:col-span-6">
                <h2 :class="prose.title">{{ $t('landing.battleship.fleet_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.battleship.fleet_body') }}</p>
                <p :class="prose.body">{{ $t('landing.battleship.fleet_free') }}</p>
            </div>

            <fleet-strip class="lg:col-span-6" />
        </section>

        <section-divider />

        <guide-faq :faqs="faqs" />
    </guide-layout>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideCta from '@/Components/GuideCta.vue';
import GuideSteps from '@/Components/GuideSteps.vue';
import GuideRows from '@/Components/GuideRows.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import FleetStrip from '@/Components/Battleship/FleetStrip.vue';
import SeaDemo from '@/Components/Battleship/SeaDemo.vue';
import { GUIDE_PROSE } from '@/Support/guides';

defineProps({
    hostSteps: { type: Array, required: true },
    playerSteps: { type: Array, required: true },
    modes: { type: Array, required: true },
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;

const still = ref(false);
const paused = ref(false);
onMounted(() => {
    still.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
});

const hits = (...positions) => positions.map((position) => ({ position, result: 'HIT' }));
const misses = (...positions) => positions.map((position) => ({ position, result: 'MISS' }));

const TASK_ICONS = [
    'skills/fishing', 'bosses/vorkath', 'skills/mining', 'bosses/giant_mole', 'skills/cooking', 'bosses/zulrah', 'skills/agility',
    'bosses/cerberus', 'skills/woodcutting', 'bosses/king_black_dragon', 'skills/slayer', 'bosses/kraken', 'skills/hunter',
];
const TASKS = Array.from({ length: 64 }, (_, position) => (position < 53
    ? { position, label: String(position), iconUrl: `/images/osrs/${TASK_ICONS[(position * 5) % TASK_ICONS.length]}.png` }
    : { position, label: null, iconUrl: null }));

const FLEET = [
    { name: 'SLOOP', length: 4, position: 9, vertical: false, shown: true },
    { name: 'SKIFF', length: 3, position: 22, vertical: true, shown: true },
    { name: 'LONGBOAT', length: 3, position: 33, vertical: false, shown: true },
    { name: 'RAFT', length: 2, position: 60, vertical: false, shown: true },
];
const INCOMING = [...hits(33, 34), ...misses(5, 27, 48)];

// One small sea per way a battle ends, in the order the server sends them.
const raft = { name: 'RAFT', length: 2, position: 10, vertical: true, shown: true };
const skiff = { name: 'SKIFF', length: 3, position: 0, vertical: false, shown: true };
const ENDINGS = [
    { ships: [skiff, raft], shots: hits(0, 1, 2, 10, 14) },
    { ships: [skiff, raft], shots: [...hits(0, 1, 2, 10), ...misses(8)] },
    { ships: [skiff, raft], shots: [...hits(1, 14), ...misses(7, 8)] },
];

const seo = {
    title: trans('landing.battleship.meta_title'),
    description: trans('landing.battleship.meta_desc'),
    image: 'battleship',
};

const sections = [
    { id: 'how-it-works', label: trans('landing.battleship.how_title') },
    { id: 'why', label: trans('landing.battleship.why_title') },
    { id: 'deciding', label: trans('landing.battleship.modes_title') },
    { id: 'fleet', label: trans('landing.battleship.fleet_title') },
    { id: 'faq', label: trans('landing.faq_title') },
];

const quickFacts = ['sea', 'teams', 'fleet', 'win'].map((key) => ({
    label: trans(`landing.battleship.fact_${key}`),
    value: trans(`landing.battleship.fact_${key}_value`),
}));
</script>
