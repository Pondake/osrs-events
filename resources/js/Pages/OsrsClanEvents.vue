<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-clan-events"
        :title="$t('landing.clan_events.title')"
        :description="$t('landing.clan_events.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
        media-class="max-w-xl"
    >
        <template #cta><guide-cta /></template>

        <template #media>
            <guide-screenshot
                corners
                src="/videos/create-event-poster-fd7f9133.webp"
                :videos="['/videos/create-event-fef31cf9.webm', '/videos/create-event-b0c268d1.mp4']"
                :width="1624"
                :height="1526"
                :alt="$t('landing.clan_events.video_create_alt')"
            />
        </template>

        <div :class="prose.pair">
            <section id="why" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.clan_events.why_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.clan_events.why_body') }}</p>
            </section>

            <section id="what-you-get" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.clan_events.what_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.clan_events.what_subtitle') }}</p>
                <guide-rows class="mt-8" :items="features" />
            </section>
        </div>

        <section-divider />

        <div :class="prose.pair">
            <section id="setup" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.clan_events.setup_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.clan_events.setup_body') }}</p>
                <u-button href="/osrs-event-ideas" class="mt-6" size="lg" color="neutral" variant="outline" trailing-icon="i-lucide-arrow-right" :label="$t('landing.event_ideas.title')" />
            </section>

            <section id="access" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.clan_events.access_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.clan_events.access_subtitle') }}</p>
                <guide-rows class="mt-8" :items="accessModes" />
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
import GuideRows from '@/Components/GuideRows.vue';
import GuideScreenshot from '@/Components/GuideScreenshot.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import { useGuides } from '@/Composables/useGuides';
import { GUIDE_PROSE } from '@/Support/guides';

const { battleshipOpen } = useGuides();

defineProps({
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;

const seo = {
    title: trans('landing.clan_events.meta_title'),
    description: trans('landing.clan_events.meta_desc'),
};

const sections = [
    { id: 'why', label: trans('landing.clan_events.why_title') },
    { id: 'what-you-get', label: trans('landing.clan_events.what_title') },
    { id: 'setup', label: trans('landing.clan_events.setup_title') },
    { id: 'access', label: trans('landing.clan_events.access_title') },
    { id: 'faq', label: trans('landing.faq_title') },
];

const quickFacts = [
    { label: trans('landing.clan_events.fact_price'), value: trans('landing.clan_events.fact_price_value') },
    { label: trans('landing.clan_events.fact_formats'), value: trans('landing.clan_events.fact_formats_value', { count: battleshipOpen.value ? 5 : 4 }) },
    { label: trans('landing.clan_events.fact_login'), value: trans('landing.clan_events.fact_login_value') },
];

const features = [
    { title: trans('landing.clan_events.feature_boards_title'), description: trans('landing.clan_events.feature_boards_desc') },
    { title: trans('landing.clan_events.feature_discord_title'), description: trans('landing.clan_events.feature_discord_desc') },
    { title: trans('landing.clan_events.feature_teams_title'), description: trans('landing.clan_events.feature_teams_desc') },
    { title: trans('landing.clan_events.feature_invites_title'), description: trans('landing.clan_events.feature_invites_desc') },
    { title: trans('landing.clan_events.feature_leaderboard_title'), description: trans('landing.clan_events.feature_leaderboard_desc') },
];

const accessModes = [
    { title: trans('landing.clan_events.access_open_title'), description: trans('landing.clan_events.access_open_desc') },
    { title: trans('landing.clan_events.access_guild_title'), description: trans('landing.clan_events.access_guild_desc') },
    { title: trans('landing.clan_events.access_invite_title'), description: trans('landing.clan_events.access_invite_desc') },
];
</script>
