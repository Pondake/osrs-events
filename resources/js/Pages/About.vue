<template>
    <seo-head :options="seo" />

    <u-main>
        <u-container class="py-12 sm:py-16 lg:py-20">
            <div class="mx-auto max-w-3xl space-y-14 sm:space-y-16">
                <header>
                    <h1 class="text-4xl font-bold text-highlighted text-balance sm:text-5xl">{{ $t('about.title') }}</h1>
                    <p class="mt-5 text-lg text-muted text-pretty">{{ $t('about.subtitle') }}</p>
                    <div class="relative mt-10">
                        <span class="osrs-corners" aria-hidden="true" />
                        <img src="/images/formats/all-formats-74261cc6.webp" :alt="$t('about.image_alt')" width="1536" height="864" class="w-full">
                    </div>
                </header>

                <section>
                    <h2 :class="prose.title">{{ $t('about.maker_title') }}</h2>
                    <p :class="prose.body">{{ $t('about.maker_body') }}</p>
                    <div class="mt-6 flex flex-wrap items-center gap-3">
                        <!-- `external`: /discord answers 302 to another origin, which an Inertia visit cannot follow. -->
                        <u-button
                            v-if="discordInviteUrl"
                            href="/discord"
                            external
                            size="lg"
                            color="neutral"
                            variant="outline"
                            icon="i-simple-icons-discord"
                            :label="$t('about.support_discord')"
                        />
                        <u-button
                            :href="kofiUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            size="lg"
                            color="neutral"
                            variant="outline"
                            icon="i-lucide-coffee"
                            :label="$t('about.donate_cta')"
                        />
                        <u-link to="/supporters" :class="textLink" class="sm:ml-2">
                            {{ $t('about.maker_supporters') }}
                            <u-icon name="i-lucide-arrow-right" class="size-4" />
                        </u-link>
                    </div>
                </section>

                <section>
                    <h2 :class="prose.title">{{ $t('about.formats_title') }}</h2>
                    <p :class="prose.body">{{ $t('about.formats_body') }}</p>
                    <ul class="mt-3 flex flex-wrap gap-x-6">
                        <li v-for="format in formats" :key="format.key">
                            <u-link :to="format.to" :class="textLink">{{ format.title }}</u-link>
                        </li>
                    </ul>
                </section>

                <section>
                    <h2 :class="prose.title">{{ $t('about.score_title') }}</h2>
                    <guide-rows class="mt-6" :items="scorers" />
                </section>

                <section>
                    <h2 :class="prose.title">{{ $t('about.data_title') }}</h2>
                    <p :class="prose.body">{{ $t('about.data_body') }}</p>
                    <u-link to="/privacy" :class="textLink" class="mt-3">
                        {{ $t('about.privacy_cta') }}
                        <u-icon name="i-lucide-arrow-right" class="size-4" />
                    </u-link>
                </section>

                <p class="text-xs text-dimmed">{{ $t('about.sound_credit') }}</p>
            </div>
        </u-container>
    </u-main>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import GuideRows from '@/Components/GuideRows.vue';
import { useGuides } from '@/Composables/useGuides';
import { EVENT_FORMATS } from '@/Support/eventFormats';
import { GUIDE_PROSE } from '@/Support/guides';
import { useCurrentPage } from '@/Support/pageState';

const page = useCurrentPage();
const { battleshipOpen } = useGuides();

const prose = GUIDE_PROSE;
const textLink = 'inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline';

const discordInviteUrl = computed(() => page.value.props?.site?.discordInviteUrl ?? null);
const kofiUrl = computed(() => page.value.props?.site?.kofiUrl ?? 'https://ko-fi.com/pondake');
const pluginAvailable = computed(() => (page.value.props?.site?.runelitePluginMode ?? 'off') !== 'off');

const formats = computed(() => EVENT_FORMATS
    .filter((format) => !format.beta || battleshipOpen.value)
    .map((format) => ({ ...format, title: trans(`home.feature_${format.key}_title`) })));

const scorers = computed(() => ['wom', ...(pluginAvailable.value ? ['plugin'] : []), 'host'].map((key) => ({
    title: trans(`about.score_${key}_title`),
    description: trans(`about.score_${key}_desc`),
})));

const seo = {
    title: trans('seo.about_title'),
    description: trans('seo.about_desc'),
};
</script>
