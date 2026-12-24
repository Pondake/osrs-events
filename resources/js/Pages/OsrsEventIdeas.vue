<template>
    <seo-head :options="seo" />

    <guide-layout
        current-path="/osrs-event-ideas"
        :title="$t('landing.event_ideas.title')"
        :description="$t('landing.event_ideas.lead')"
    >
        <template #cta><guide-cta /></template>

        <section id="formats">
            <h2 :class="prose.title">{{ $t('landing.event_ideas.formats_title') }}</h2>
            <p :class="prose.body" class="max-w-3xl">{{ $t('landing.event_ideas.intro') }}</p>

            <ul class="mt-10 grid gap-6 lg:grid-cols-2">
                <li v-for="idea in supported" :key="idea.title" class="lg:last:odd:col-span-2">
                    <u-link :to="idea.to" class="group flex h-full flex-col gap-5 bg-default/70 p-5 ring ring-default transition hover:bg-elevated/80 hover:ring-primary/50 sm:flex-row">
                        <img v-if="idea.image" :src="idea.image" alt="" width="640" :height="idea.height" loading="lazy" class="aspect-square w-full shrink-0 self-start object-cover object-top ring ring-default sm:w-44" />
                        <battle-sea v-else v-bind="BATTLE_EXAMPLE" aria-hidden="true" class="w-full shrink-0 self-start sm:w-44!" />
                        <div class="flex flex-col">
                            <h3 class="flex items-center gap-3 text-xl text-highlighted">{{ idea.title }}<beta-badge v-if="idea.beta" /></h3>
                            <p class="mt-1 text-sm text-primary">{{ idea.meta }}</p>
                            <p class="mt-3 grow text-muted text-pretty">{{ idea.desc }}</p>
                            <span class="mt-4 inline-flex items-center gap-1 font-medium text-primary">
                                {{ $t('home.format_guide') }}
                                <u-icon name="i-lucide-arrow-right" class="size-4 transition group-hover:translate-x-0.5" />
                            </span>
                        </div>
                    </u-link>
                </li>
            </ul>

            <ul class="mt-12 grid gap-x-12 gap-y-10 lg:grid-cols-2">
                <li v-for="idea in upcoming" :key="idea.title" class="flex gap-5">
                    <span class="grid size-10 shrink-0 place-items-center bg-elevated ring ring-accented" aria-hidden="true">
                        <u-icon :name="idea.icon" class="size-5 text-muted" />
                    </span>
                    <div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <h3 class="text-xl text-highlighted">{{ idea.title }}</h3>
                            <u-badge :label="$t('nav.badge_soon')" color="neutral" variant="subtle" size="sm" />
                        </div>
                        <p class="mt-1 text-sm text-muted">{{ idea.meta }}</p>
                        <p class="mt-3 text-muted text-pretty">{{ idea.desc }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <section-divider />

        <div :class="prose.pair">
            <section id="pick" :class="prose.splitBody">
                <h2 :class="prose.title">{{ $t('landing.event_ideas.pick_title') }}</h2>
                <p :class="prose.body">{{ $t('landing.event_ideas.pick_body') }}</p>
            </section>

            <section id="supported" :class="prose.splitLead">
                <h2 :class="prose.title">{{ $t('landing.event_ideas.supported_title') }}</h2>
                <p :class="prose.body">{{ $t(battleshipOpen ? 'landing.event_ideas.supported_body_battleship' : 'landing.event_ideas.supported_body') }}</p>
            </section>
        </div>
    </guide-layout>
</template>

<script setup>
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideLayout from '@/Components/GuideLayout.vue';
import GuideCta from '@/Components/GuideCta.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import BetaBadge from '@/Components/BetaBadge.vue';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import { useGuides } from '@/Composables/useGuides';
import { BATTLE_EXAMPLE } from '@/Support/battleship';
import { GUIDE_PROSE } from '@/Support/guides';

const { battleshipOpen } = useGuides();

const prose = GUIDE_PROSE;

const seo = {
    title: trans('landing.event_ideas.meta_title'),
    description: trans('landing.event_ideas.meta_desc'),
};

const idea = (n, extra) => ({
    title: trans(`landing.event_ideas.idea${n}_title`),
    meta: trans(`landing.event_ideas.idea${n}_meta`),
    desc: trans(`landing.event_ideas.idea${n}_desc`),
    ...extra,
});

const supported = [
    idea(1, { to: '/osrs-snakes-and-ladders', image: '/videos/preview-snakes-ladders-poster-ecb74a8c.webp', height: 640 }),
    idea(2, { to: '/osrs-bingo', image: '/videos/preview-bingo-poster-06a0891f.webp', height: 640 }),
    idea(3, { to: '/osrs-drop-race', image: '/videos/preview-drop-race-poster-9f0a46dd.webp', height: 804 }),
    idea(4, { to: '/osrs-skill-race', image: '/videos/preview-skill-race-poster-21db0f45.webp', height: 804 }),
    ...(battleshipOpen.value ? [idea(7, { to: '/osrs-battleship', beta: true, desc: trans('landing.event_ideas.idea7_desc_live') })] : []),
];

// No event type behind these yet.
const upcoming = [
    idea(5, { icon: 'i-lucide-timer' }),
    idea(6, { icon: 'i-lucide-scroll-text' }),
    ...(battleshipOpen.value ? [] : [idea(7, { icon: 'i-lucide-ship' })]),
    idea(8, { icon: 'i-lucide-book-open' }),
];
</script>
