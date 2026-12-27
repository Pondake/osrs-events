<template>
    <seo-head :options="seo" />

    <u-main>
        <u-container class="py-12 sm:py-16">
            <header class="relative max-w-2xl">
                <h1 class="text-4xl font-bold text-highlighted text-balance sm:text-5xl">{{ $t('supporters.title') }}</h1>
                <p class="mt-5 text-lg text-muted text-pretty">{{ $t('supporters.subtitle') }}</p>
            </header>

            <div v-if="manage" class="mt-8 space-y-3">
                <div class="flex flex-wrap gap-2">
                    <u-button icon="i-lucide-plus" class="max-sm:min-h-11" :label="$t('admin.create_supporter')" @click="showModal = true" />
                    <u-button href="/admin/supporters" icon="i-lucide-pencil" color="neutral" variant="outline" class="max-sm:min-h-11" :label="$t('supporters.manage')" />
                </div>
                <supporters-demo :demo="manage.demo" />
            </div>

            <!-- Phones and tablets get a camp of their own shape; the hidden one loads no images. -->
            <supporters-camp :supporters="supporters" layout="wide" class="max-lg:hidden" />
            <supporters-camp :supporters="supporters" layout="tall" class="mx-auto mt-6 max-w-lg lg:hidden" />

            <div class="mt-10 grid gap-12 lg:grid-cols-12">
                <section class="lg:col-span-7">
                    <h2 :class="prose.title">{{ $t('supporters.donate_title') }}</h2>
                    <p :class="prose.body">{{ $t('supporters.donate_body') }}</p>
                    <u-button
                        :href="kofiUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        size="lg"
                        icon="i-lucide-coffee"
                        class="mt-6 max-sm:min-h-11"
                        :label="$t('about.donate_cta')"
                    />
                    <p class="mt-3 text-sm text-muted">{{ $t('supporters.donate_methods') }}</p>
                </section>

                <div class="text-sm text-muted lg:col-span-4 lg:col-start-9 lg:self-end">
                    <p>{{ supporters.length ? $t('supporters.consent_note') : $t('supporters.empty_body') }}</p>
                    <a v-if="discordInviteUrl" href="/discord" class="mt-1 inline-flex min-h-11 items-center underline underline-offset-2 transition-colors hover:text-primary">{{ $t('supporters.consent_discord') }}</a>
                </div>
            </div>
        </u-container>

        <client-only v-if="manage">
            <supporter-settings-modal v-model:open="showModal" :roles="manage.roles" :kinds="manage.kinds" />
        </client-only>
    </u-main>
</template>

<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import ClientOnly from '@/Components/ClientOnly.vue';
import SeoHead from '@/Components/SeoHead.vue';
import SupportersCamp from '@/Components/SupportersCamp.vue';
import SupportersDemo from '@/Components/SupportersDemo.vue';
import { GUIDE_PROSE } from '@/Support/guides';
import { useCurrentPage } from '@/Support/pageState';
import { useAdminLive } from '@/Composables/useAdminLive';

const SupporterSettingsModal = defineAsyncComponent(() => import('@/Components/SupporterSettingsModal.vue'));

const props = defineProps({
    // { id, name, kind, link, roles }[]
    supporters: { type: Array, required: true },
    // { roles, kinds, demo }, admins only
    manage: { type: Object, default: null },
});

const prose = GUIDE_PROSE;
const showModal = ref(false);
const page = useCurrentPage();
const discordInviteUrl = computed(() => page.value.props?.site?.discordInviteUrl ?? null);
const kofiUrl = computed(() => page.value.props?.site?.kofiUrl ?? 'https://ko-fi.com/pondake');

// Everybody else gets the list as it is when they open the page: a live channel holds a server worker per visitor.
if (props.manage) useAdminLive('supporters', ['supporters', 'manage']);

const seo = {
    title: trans('seo.supporters_title'),
    description: trans('seo.supporters_desc'),
};
</script>
