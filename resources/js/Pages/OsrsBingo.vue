<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-bingo"
        :title="$t('landing.bingo.title')"
        :description="$t('landing.bingo.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
    >
        <template #cta><guide-cta type="BINGO" /></template>

        <template #media>
            <guide-screenshot
                corners
                src="/videos/preview-bingo-poster-06a0891f.webp"
                :videos="['/videos/preview-bingo-10fff434.webm', '/videos/preview-bingo-d301f95d.mp4']"
                :width="640"
                :height="640"
                :alt="$t('landing.bingo.video_card_alt')"
            />
        </template>

        <section id="how-it-works">
            <h2 :class="prose.title">{{ $t('landing.bingo.how_title') }}</h2>

            <guide-steps class="mt-10" :title="$t('landing.bingo.host_title')" :subtitle="$t('landing.bingo.host_subtitle')" :steps="hostSteps" />

            <guide-steps class="mt-16" :title="$t('landing.bingo.player_title')" :subtitle="$t('landing.bingo.player_subtitle')" :steps="playerSteps">
                <template #media>
                    <guide-screenshot
                        src="/videos/bingo-review-poster-c9187e84.webp"
                        :videos="['/videos/bingo-review-7b6ccd2f.webm', '/videos/bingo-review-e9250b26.mp4']"
                        :width="1288"
                        :height="1460"
                        :alt="$t('landing.bingo.video_review_alt')"
                    />
                </template>
            </guide-steps>
        </section>

        <section-divider />

        <guide-fill id="fill" :title="$t('landing.bingo.fill_title')" :body="$t('landing.bingo.fill_body')" :items="fillPoints">
            <guide-screenshot
                class="max-sm:hidden"
                corners
                src="/videos/fill-card-poster-bdc5bcb6.webp"
                :videos="['/videos/fill-card-c3409eb5.webm', '/videos/fill-card-2a544daa.mp4']"
                :width="1288"
                :height="1376"
                :alt="$t('landing.bingo.video_fill_alt')"
            />
            <!-- Recorded on a phone, for a phone. A hidden loop never scrolls into view, so it never loads. -->
            <guide-screenshot
                class="mx-auto max-w-sm sm:hidden"
                corners
                src="/videos/fill-card-phone-poster-b68c134c.webp"
                :videos="['/videos/fill-card-phone-88633342.webm', '/videos/fill-card-phone-ecef54cd.mp4']"
                :width="844"
                :height="1568"
                :alt="$t('landing.bingo.video_fill_phone_alt')"
            />
        </guide-fill>

        <section-divider />

        <div :class="prose.pair">
            <section id="why" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.bingo.why_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.bingo.why_body') }}</p>
            </section>

            <section id="win-conditions" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.bingo.modes_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.bingo.modes_subtitle') }}</p>

                <guide-rows class="mt-8" :items="modes">
                    <template #visual="{ index }">
                        <bingo-preview :size="5" v-bind="MODE_CARDS[index]" class="w-24 sm:w-28" />
                    </template>
                </guide-rows>
            </section>
        </div>

        <section id="teams" class="grid items-center gap-8 lg:grid-cols-12 lg:gap-12">
            <div class="lg:col-span-7">
                <h2 :class="prose.title">{{ $t('landing.bingo.teams_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.bingo.teams_body') }}</p>
                <p :class="prose.body">{{ $t('landing.bingo.teams_push') }}</p>
            </div>

            <guide-screenshot
                class="mx-auto w-full max-w-72 lg:col-span-4 lg:col-start-9"
                src="/videos/team-push-poster-69d39ad0.webp"
                :videos="['/videos/team-push-1194976a.webm', '/videos/team-push-33b339c8.mp4']"
                :width="808"
                :height="1456"
                :alt="$t('landing.bingo.video_push_alt')"
            />
        </section>

        <section id="tile-ideas" class="relative bg-elevated/50 p-6 ring ring-default sm:p-8">
            <span class="osrs-corners" aria-hidden="true" />
            <h2 class="text-2xl text-highlighted">{{ $t('landing.bingo.tile_ideas_title') }}</h2>
            <p class="mt-3 max-w-3xl text-muted text-pretty">{{ $t('landing.bingo.tile_ideas_body') }}</p>
            <u-button href="/osrs-bingo-tile-ideas" class="mt-6" size="lg" color="neutral" variant="outline" trailing-icon="i-lucide-arrow-right" :label="$t('landing.tile_ideas.title')" />
        </section>

        <section-divider />

        <guide-faq :faqs="faqs" />
    </guide-layout>
</template>

<script setup>
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideCta from '@/Components/GuideCta.vue';
import GuideFill from '@/Components/GuideFill.vue';
import GuideSteps from '@/Components/GuideSteps.vue';
import BingoPreview from '@/Components/BingoPreview.vue';
import GuideRows from '@/Components/GuideRows.vue';
import GuideScreenshot from '@/Components/GuideScreenshot.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import { GUIDE_PROSE } from '@/Support/guides';

const prose = GUIDE_PROSE;

defineProps({
    hostSteps: { type: Array, required: true },
    playerSteps: { type: Array, required: true },
    modes: { type: Array, required: true },
    faqs: { type: Array, required: true },
});


const seo = {
    title: trans('landing.bingo.meta_title'),
    description: trans('landing.bingo.meta_desc'),
    image: 'bingo',
};

// One card per win condition, in the order the server sends them.
const MODE_CARDS = [
    { completed: [1, 5, 6, 7, 8, 9, 13, 21] },
    { completed: [...Array(25).keys()] },
    { completed: [0, 6, 18, 24], free: [12] },
];

const fillPoints = [1, 2, 3, 4].map((i) => ({
    title: trans(`landing.bingo.fill_point${i}_title`),
    description: trans(`landing.bingo.fill_point${i}_desc`),
}));

const sections = [
    { id: 'how-it-works', label: trans('landing.bingo.how_title') },
    { id: 'fill', label: trans('landing.bingo.fill_title') },
    { id: 'why', label: trans('landing.bingo.why_title') },
    { id: 'win-conditions', label: trans('landing.bingo.modes_title') },
    { id: 'teams', label: trans('landing.bingo.teams_title') },
    { id: 'tile-ideas', label: trans('landing.bingo.tile_ideas_title') },
    { id: 'faq', label: trans('landing.faq_title') },
];

const quickFacts = [
    { label: trans('landing.bingo.fact_grid'), value: '3×3 – 10×10' },
    { label: trans('landing.bingo.fact_win'), value: trans('landing.bingo.fact_win_value') },
    { label: trans('landing.bingo.fact_approval'), value: trans('landing.bingo.fact_approval_value') },
    { label: trans('landing.bingo.fact_players'), value: trans('landing.bingo.fact_players_value') },
];
</script>
