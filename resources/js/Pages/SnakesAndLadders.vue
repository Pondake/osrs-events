<template>
    <!-- :title as a Head PROP, not a literal <title> child element — the
         latter double-applies against createInertiaApp's global `title`
         template callback (app.js/ssr.js) during client-side hydration.
         SSR output looked correct either way (the server-side head merge
         collapses it), but the client-rendered document.title after
         hydration came out as "X - X - OSRS Events" until switched to the
         prop form, which is also Inertia's documented pattern. -->
    <Head :title="resolved.title">
        <meta name="description" :content="resolved.description" />
        <link rel="canonical" :href="canonical" />

        <meta name="robots" :content="robots" />

        <meta property="og:title" :content="resolved.title" />
        <meta property="og:description" :content="resolved.description" />
        <meta property="og:type" content="website" />
        <meta property="og:url" :content="canonical" />
        <meta property="og:site_name" content="OSRS Events" />
        <meta property="og:image" :content="imageUrl" />
        <meta property="og:image:width" content="1200" />
        <meta property="og:image:height" content="630" />
        <meta property="og:image:type" :content="imageType" />
        <meta property="og:image:alt" :content="resolved.title" />

        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" :content="resolved.title" />
        <meta name="twitter:description" :content="resolved.description" />
        <meta name="twitter:image" :content="imageUrl" />

        <!-- JSON-LD is intentionally NOT emitted here — see
             LandingController::snakesAndLadders()'s View::share('jsonLd', ...)
             and app.blade.php. Putting it through Inertia's <Head> component
             (v-html on a <script> tag) renders as a literal innerHTML="..."
             HTML ATTRIBUTE during SSR, not the tag's text content — invisible
             to crawlers reading raw pre-hydration HTML. Confirmed by curling
             this exact route's SSR output; see the branch's evaluation notes. -->
    </Head>

    <guide-layout
        current-path="/osrs-snakes-and-ladders"
        :title="$t('landing.snakes.title')"
        :description="$t('landing.snakes.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
    >
        <template #cta><guide-cta type="SNAKES_LADDERS" /></template>

        <template #media>
            <guide-screenshot
                corners
                src="/videos/preview-snakes-ladders-poster-ecb74a8c.webp"
                :videos="['/videos/preview-snakes-ladders-66b1e1f3.webm', '/videos/preview-snakes-ladders-360be177.mp4']"
                :width="640"
                :height="640"
                :alt="$t('landing.snakes.video_board_alt')"
            />
        </template>

        <section id="how-it-works">
            <h2 :class="prose.title">{{ $t('landing.snakes.how_title') }}</h2>

            <guide-steps class="mt-10" :title="$t('landing.snakes.host_title')" :subtitle="$t('landing.snakes.host_subtitle')" :steps="hostSteps" />

            <guide-steps class="mt-16" :title="$t('landing.snakes.player_title')" :subtitle="$t('landing.snakes.player_subtitle')" :steps="playerSteps">
                <template #media>
                    <guide-screenshot
                        src="/images/guides/snakes-board-2d6f2bf0.webp"
                        :width="1856"
                        :height="1856"
                        :alt="$t('landing.snakes.screenshot_board_alt')"
                    />
                    <guide-screenshot
                        class="mt-6"
                        src="/images/guides/snakes-winner-26774f1b.webp"
                        :width="1304"
                        :height="408"
                        :alt="$t('landing.snakes.screenshot_winner_alt')"
                    />
                </template>
            </guide-steps>
        </section>

        <section-divider />

        <guide-fill id="fill" :title="$t('landing.snakes.fill_title')" :body="$t('landing.snakes.fill_body')" :items="fillPoints">
            <guide-screenshot
                class="max-sm:hidden"
                corners
                src="/videos/fill-board-poster-9bc7b8c8.webp"
                :videos="['/videos/fill-board-8eea11c7.webm', '/videos/fill-board-ee3dc8ea.mp4']"
                :width="1288"
                :height="1376"
                :alt="$t('landing.snakes.video_fill_alt')"
            />
            <!-- Recorded on a phone, for a phone. A hidden loop never scrolls into view, so it never loads. -->
            <guide-screenshot
                class="mx-auto max-w-sm sm:hidden"
                corners
                src="/videos/fill-board-phone-poster-d71952cd.webp"
                :videos="['/videos/fill-board-phone-f2c25c28.webm', '/videos/fill-board-phone-1e7da8ac.mp4']"
                :width="844"
                :height="1568"
                :alt="$t('landing.snakes.video_fill_phone_alt')"
            />
        </guide-fill>

        <section-divider />

        <div :class="prose.pair">
            <div class="space-y-12 lg:col-span-5">
                <section id="why">
                    <h2 :class="prose.title">{{ $t('landing.snakes.why_title') }}</h2>
                    <p :class="prose.body">{{ $t('landing.snakes.why_body') }}</p>
                </section>

                <section id="modes">
                    <h2 :class="prose.title">{{ $t('landing.snakes.modes_title') }}</h2>
                    <p :class="prose.body">{{ $t('landing.snakes.modes_body') }}</p>
                </section>
            </div>

            <section id="sizes" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.snakes.sizes_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.snakes.sizes_subtitle') }}</p>

                <guide-rows class="mt-8" :items="sizes">
                    <template #visual="{ index }">
                        <board-preview :size="BOARD_SIZES[index]" class="w-28 sm:w-40" />
                    </template>
                </guide-rows>
            </section>
        </div>

        <section-divider />

        <guide-faq :faqs="faqs" />
    </guide-layout>
</template>

<script setup>
import { trans } from 'laravel-vue-i18n';
import { useSeoData } from '@/Composables/useSeo';
import BoardPreview from '@/Components/BoardPreview.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideCta from '@/Components/GuideCta.vue';
import GuideFill from '@/Components/GuideFill.vue';
import GuideSteps from '@/Components/GuideSteps.vue';
import GuideRows from '@/Components/GuideRows.vue';
import GuideScreenshot from '@/Components/GuideScreenshot.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import { GUIDE_PROSE } from '@/Support/guides';

defineProps({
    hostSteps: { type: Array, required: true },
    playerSteps: { type: Array, required: true },
    sizes: { type: Array, required: true },
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;

// No `jsonLd` option here — the real FAQPage/HowTo structured data for this
// page is built and shared entirely in LandingController::snakesAndLadders()
// via View::share('jsonLd', ...) straight into app.blade.php, specifically
// to sidestep Inertia's own JSON-LD SSR gotcha (see that controller method's
// own comment).
const { resolved, canonical, imageUrl, imageType, robots, Head } = useSeoData({
    title: trans('landing.snakes.meta_title'),
    description: trans('landing.snakes.meta_desc'),
    image: 'snakes-ladders',
});

const BOARD_SIZES = ['SIZE_5X5', 'SIZE_7X7', 'SIZE_9X9'];

const fillPoints = [1, 2, 3, 4].map((i) => ({
    title: trans(`landing.snakes.fill_point${i}_title`),
    description: trans(`landing.snakes.fill_point${i}_desc`),
}));

const sections = [
    { id: 'how-it-works', label: trans('landing.snakes.how_title') },
    { id: 'fill', label: trans('landing.snakes.fill_title') },
    { id: 'why', label: trans('landing.snakes.why_title') },
    { id: 'sizes', label: trans('landing.snakes.sizes_title') },
    { id: 'modes', label: trans('landing.snakes.modes_title') },
    { id: 'faq', label: trans('landing.faq_title') },
];

const quickFacts = [
    { label: trans('landing.snakes.fact_sizes'), value: '5×5 – 9×9' },
    { label: trans('landing.snakes.fact_rolls'), value: trans('landing.snakes.fact_rolls_value') },
    { label: trans('landing.snakes.fact_players'), value: trans('landing.snakes.fact_players_value') },
    { label: trans('landing.snakes.fact_access'), value: trans('landing.snakes.fact_access_value') },
];
</script>
