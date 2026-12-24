<template>
    <u-main>
        <u-container class="py-10 sm:py-14 lg:py-16">
            <header class="grid gap-10 lg:grid-cols-12 lg:items-center lg:gap-12">
                <div :class="$slots.media ? 'lg:col-span-6' : 'lg:col-span-7'">
                    <h1 class="text-4xl font-bold text-highlighted text-balance sm:text-5xl">{{ title }}</h1>
                    <beta-badge v-if="beta" class="mt-3" />
                    <p class="mt-5 max-w-xl text-lg text-muted text-pretty">{{ description }}</p>
                    <div class="mt-8 flex flex-wrap gap-3 max-sm:*:grow max-sm:*:justify-center">
                        <slot name="cta" />
                    </div>
                    <guide-facts v-if="$slots.media && quickFacts.length" :facts="quickFacts" class="mt-10 max-w-md" />
                </div>

                <div v-if="$slots.media" class="lg:col-span-6 lg:justify-self-end w-full" :class="mediaClass">
                    <slot name="media" />
                </div>
                <guide-facts v-else-if="quickFacts.length" :facts="quickFacts" class="lg:col-span-4 lg:col-start-9" />
            </header>

            <!-- Desktop only: on a phone it is one more thing to scroll past. -->
            <nav v-if="sections.length > 3" :aria-label="$t('guide.on_this_page')" class="mt-14 hidden flex-wrap items-baseline gap-x-6 gap-y-2 text-sm lg:flex">
                <span class="font-semibold text-highlighted">{{ $t('guide.on_this_page') }}</span>
                <a v-for="section in sections" :key="section.id" :href="`#${section.id}`" @click.exact="jumpTo($event, section.id)" class="text-muted transition-colors hover:text-primary">{{ section.label }}</a>
            </nav>

            <article class="mt-16 space-y-16 sm:space-y-20 lg:mt-20 [&_section]:scroll-mt-24 [&_section]:outline-none">
                <slot />
            </article>

            <section-divider class="my-16 sm:my-20" />

            <nav :aria-label="$t('guide.other_guides')">
                <h2 class="text-3xl text-highlighted sm:text-4xl">{{ $t('guide.other_guides') }}</h2>
                <ul class="mt-6 grid gap-x-10 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="link in otherGuides" :key="link.to">
                        <u-link :to="link.to" class="group flex min-h-11 items-start gap-3 py-4">
                            <u-icon :name="link.icon" class="mt-0.5 size-5 shrink-0 text-dimmed group-hover:text-primary" />
                            <span>
                                <span class="block font-semibold text-highlighted group-hover:text-primary">{{ link.label }}</span>
                                <span class="mt-0.5 block text-sm text-muted">{{ link.description }}</span>
                            </span>
                        </u-link>
                    </li>
                </ul>
            </nav>
        </u-container>
    </u-main>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import GuideFacts from '@/Components/GuideFacts.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import BetaBadge from '@/Components/BetaBadge.vue';
import { useGuides } from '@/Composables/useGuides';

const { guideLinks } = useGuides();

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
    // { id, label }[]: anchors a <section :id> in the slotted content carries.
    sections: { type: Array, default: () => [] },
    // { label, value }[]
    quickFacts: { type: Array, default: () => [] },
    mediaClass: { type: String, default: 'max-w-lg' },
    beta: { type: Boolean, default: false },
    // This page's own path, so it doesn't link to itself.
    currentPath: { type: String, required: true },
});

const otherGuides = computed(() => guideLinks.value
    .filter((link) => link.to !== props.currentPath)
    .map((link) => ({
        ...link,
        label: trans(`home.guide_link_${link.key}`),
        description: trans(`home.guide_${link.key}_desc`),
    })));

// Scripted because `scroll-behavior: smooth` on the page would also animate
// Inertia's own jump to the top on every visit.
function jumpTo(event, id) {
    const section = document.getElementById(id);
    if (!section) return;

    event.preventDefault();
    const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    section.scrollIntoView({ behavior: still ? 'auto' : 'smooth' });
    // Keeps Inertia's history state, which a native hash change would drop.
    window.history.replaceState(window.history.state, '', `#${id}`);
    section.tabIndex = -1;
    section.focus({ preventScroll: true });
}
</script>
