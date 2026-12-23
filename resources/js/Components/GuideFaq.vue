<template>
    <section id="faq">
        <h2 :class="prose.title">{{ $t('landing.faq_title') }}</h2>
        <div class="mt-8 grid gap-10 lg:grid-cols-2 lg:gap-12" :class="{ 'max-lg:gap-0': !columns[0].title }">
            <div v-for="column in columns" :key="column.key">
                <h3 v-if="column.title" class="mb-2 text-xl text-highlighted">{{ column.title }}</h3>
                <!-- Native <details>: works without JS and needs nothing for SSR. -->
                <details v-for="faq in column.faqs" :key="faq.question" class="group border-b border-default">
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 py-3 font-semibold text-highlighted marker:content-none hover:text-primary">
                        <span class="text-pretty">{{ faq.question }}</span>
                        <u-icon name="i-lucide-chevron-down" class="size-4 shrink-0 text-muted transition-transform group-open:rotate-180" />
                    </summary>
                    <p class="pb-5 pr-7 text-muted leading-relaxed text-pretty">{{ faq.answer }}</p>
                </details>
            </div>
        </div>
        <p v-if="supportUrl" class="mt-8 flex flex-wrap items-center gap-x-2 text-highlighted">
            {{ $t('landing.faq_more') }}
            <a :href="supportUrl" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-semibold text-primary underline-offset-4 hover:underline max-sm:min-h-11">
                <u-icon name="i-simple-icons-discord" class="size-4 shrink-0" />
                {{ $t('landing.faq_more_link') }}
            </a>
        </p>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { GUIDE_PROSE } from '@/Support/guides';

const props = defineProps({
    // `group` is 'host', 'player' or 'all' (see LandingController::FAQS).
    faqs: { type: Array, required: true },
});

const prose = GUIDE_PROSE;
const page = usePage();
const supportUrl = computed(() => page.props?.site?.discordSupportUrl ?? null);

const columns = computed(() => {
    const host = props.faqs.filter((faq) => faq.group === 'host');

    if (host.length) {
        return [
            { key: 'host', title: trans('landing.faq_host'), faqs: host },
            { key: 'player', title: trans('landing.faq_player'), faqs: props.faqs.filter((faq) => faq.group === 'player') },
        ];
    }

    const half = Math.ceil(props.faqs.length / 2);

    return [
        { key: 'first', title: null, faqs: props.faqs.slice(0, half) },
        { key: 'second', title: null, faqs: props.faqs.slice(half) },
    ];
});
</script>
