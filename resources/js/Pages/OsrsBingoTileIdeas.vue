<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-bingo-tile-ideas"
        :title="$t('landing.tile_ideas.title')"
        :description="$t('landing.tile_ideas.lead')"
        :sections="sections"
        :quick-facts="quickFacts"
    >
        <template #cta>
            <u-button href="/osrs-bingo" size="xl" color="primary" icon="i-lucide-grid-3x3" :label="$t('landing.tile_ideas.cta_bingo')" />
            <u-button to="/events?type=bingo" size="xl" color="neutral" variant="outline" trailing-icon="i-lucide-arrow-right" :label="$t('landing.cta_browse')" />
        </template>

        <template #media>
            <!-- Nine of the tiles below, mixed the way the balance rules say. -->
            <div class="relative bg-default p-2 ring ring-default" aria-hidden="true">
                <span class="osrs-corners" />
                <div class="grid grid-cols-3 gap-1.5">
                    <div v-for="tile in sampleCard" :key="tile.title" class="flex aspect-square flex-col items-center justify-center gap-2 bg-elevated p-2 text-center ring ring-default">
                        <u-icon :name="tile.icon" class="size-5 text-primary sm:size-6" />
                        <span class="text-xs font-medium text-highlighted text-balance sm:text-sm">{{ tile.title }}</span>
                    </div>
                </div>
            </div>
        </template>

        <section id="balance" :class="prose.split">
            <div :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.tile_ideas.balance_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.tile_ideas.intro') }}</p>
            </div>
            <div :class="prose.splitBody">
                <p class="mb-6 text-muted">{{ $t('landing.tile_ideas.balance_intro') }}</p>
                <guide-rows :items="tips" />
            </div>
        </section>

        <section-divider />

        <section v-for="tier in tiers" :id="tier.id" :key="tier.id">
            <h2 :class="prose.title" class="flex items-center gap-3">
                <u-icon :name="tier.icon" class="size-7 shrink-0 text-primary" />
                {{ tier.title }}
            </h2>
            <p :class="prose.body" class="max-w-3xl">{{ tier.intro }}</p>

            <!-- Squares side by side, like the card they are meant for. -->
            <ul class="mt-6 grid gap-1.5 bg-default p-2 ring ring-default sm:grid-cols-2" :class="tier.tiles.length % 4 ? 'lg:grid-cols-3' : 'lg:grid-cols-4'">
                <li v-for="tile in tier.tiles" :key="tile.title" class="bg-elevated p-4 ring ring-default">
                    <h3 class="font-sans! text-base font-semibold text-highlighted text-balance">{{ tile.title }}</h3>
                    <p class="mt-1.5 text-sm text-muted text-pretty">{{ tile.description }}</p>
                </li>
            </ul>
        </section>

        <section-divider />

        <guide-faq :faqs="faqs" />
    </guide-layout>
</template>

<script setup>
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideRows from '@/Components/GuideRows.vue';
import GuideFaq from '@/Components/GuideFaq.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import { GUIDE_PROSE } from '@/Support/guides';

const prose = GUIDE_PROSE;

const props = defineProps({
    tips: { type: Array, required: true },
    tiers: { type: Array, required: true },
    faqs: { type: Array, required: true },
});

const seo = {
    title: trans('landing.tile_ideas.meta_title'),
    description: trans('landing.tile_ideas.meta_desc'),
    image: 'bingo',
};

const sections = [
    { id: 'balance', label: trans('landing.tile_ideas.balance_title') },
    ...props.tiers.map((tier) => ({ id: tier.id, label: tier.title })),
    { id: 'faq', label: trans('landing.faq_title') },
];

// [tier, tile] pairs: a third starter, a third bossing, the rest long grinds.
const sampleCard = [[0, 0], [1, 1], [4, 0], [1, 2], [2, 7], [0, 5], [3, 0], [0, 3], [1, 7]]
    .map(([tier, tile]) => ({ icon: props.tiers[tier].icon, title: props.tiers[tier].tiles[tile].title }));

const tileCount = props.tiers.reduce((sum, tier) => sum + tier.tiles.length, 0);

const quickFacts = [
    { label: trans('landing.tile_ideas.fact_tiles'), value: String(tileCount) },
    { label: trans('landing.tile_ideas.fact_tiers'), value: trans('landing.tile_ideas.fact_tiers_value') },
    { label: trans('landing.tile_ideas.fact_size'), value: '5×5' },
];
</script>
