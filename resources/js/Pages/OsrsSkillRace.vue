<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-skill-race"
        :title="$t('landing.skill_race.title')"
        :description="$t('landing.skill_race.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
        media-class="max-w-md"
    >
        <template #cta><guide-cta type="SKILL_RACE" /></template>

        <template #media>
            <guide-screenshot
                corners
                src="/videos/preview-skill-race-poster-21db0f45.webp"
                :videos="['/videos/preview-skill-race-e2e53e57.webm', '/videos/preview-skill-race-bfa4478c.mp4']"
                :width="640"
                :height="804"
                :alt="$t('landing.skill_race.video_board_alt')"
            />
        </template>

        <section id="how-it-works">
            <h2 :class="prose.title">{{ $t('landing.skill_race.how_title') }}</h2>

            <guide-steps class="mt-10" :title="$t('landing.skill_race.host_title')" :subtitle="$t('landing.skill_race.host_subtitle')" :steps="hostSteps">
                <template #media>
                    <guide-screenshot
                        src="/images/guides/event-templates.webp"
                        :width="1344"
                        :height="2672"
                        crop="aspect-[4/5]"
                        :alt="$t('landing.skill_race.screenshot_editor_alt')"
                    />
                </template>
            </guide-steps>

            <guide-steps class="mt-16" :title="$t('landing.skill_race.player_title')" :subtitle="$t('landing.skill_race.player_subtitle')" :steps="playerSteps"></guide-steps>
        </section>

        <section-divider />

        <div :class="prose.pair">
            <section id="why" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.skill_race.why_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.skill_race.why_body') }}</p>
            </section>

            <section id="tracking" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.skill_race.modes_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.skill_race.modes_subtitle') }}</p>

                <guide-rows class="mt-8" :items="modes" />
            </section>
        </div>

        <section-divider />

        <guide-faq :faqs="faqs" />
    </guide-layout>
</template>

<script setup>
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideCta from '@/Components/GuideCta.vue';
import GuideSteps from '@/Components/GuideSteps.vue';
import GuideRows from '@/Components/GuideRows.vue';
import GuideScreenshot from '@/Components/GuideScreenshot.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import { GUIDE_PROSE } from '@/Support/guides';

defineProps({
    hostSteps: { type: Array, required: true },
    playerSteps: { type: Array, required: true },
    modes: { type: Array, required: true },
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;

const seo = {
    title: trans('landing.skill_race.meta_title'),
    description: trans('landing.skill_race.meta_desc'),
    image: 'skill-race',
};

const sections = [
    { id: 'how-it-works', label: trans('landing.skill_race.how_title') },
    { id: 'why', label: trans('landing.skill_race.why_title') },
    { id: 'tracking', label: trans('landing.skill_race.modes_title') },
    { id: 'faq', label: trans('landing.faq_title') },
];

const quickFacts = [
    { label: trans('landing.skill_race.fact_metric'), value: trans('landing.skill_race.fact_metric_value') },
    { label: trans('landing.skill_race.fact_scoring'), value: trans('landing.skill_race.fact_scoring_value') },
    { label: trans('landing.skill_race.fact_setup'), value: trans('landing.skill_race.fact_setup_value') },
    { label: trans('landing.skill_race.fact_players'), value: trans('landing.skill_race.fact_players_value') },
];
</script>
