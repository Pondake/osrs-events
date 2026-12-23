<template>
    <section id="faq" :class="prose.split">
        <h2 :class="[prose.title, prose.splitLead]">{{ $t('landing.faq_title') }}</h2>
        <!-- Native <details>: works without JS and needs nothing for SSR. -->
        <div :class="prose.splitBody">
            <details v-for="faq in faqs" :key="faq.question" class="group border-b border-default py-4 first:pt-0 last:border-b-0" open>
                <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold text-highlighted marker:content-none">
                    <span>{{ faq.question }}</span>
                    <u-icon name="i-lucide-chevron-down" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-180" />
                </summary>
                <p class="mt-1 text-muted leading-relaxed text-pretty">{{ faq.answer }}</p>
            </details>
        </div>
    </section>
</template>

<script setup>
import { GUIDE_PROSE } from '@/Support/guides';

defineProps({
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;
</script>
