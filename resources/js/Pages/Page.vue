<template>
    <seo-head :options="seo" />

    <u-main>
        <u-page>
            <u-container class="py-12 sm:py-16 lg:py-20">
                <div class="mx-auto max-w-3xl">
                    <header class="mb-8 sm:mb-10">
                        <h1 class="text-4xl font-bold text-highlighted text-balance sm:text-5xl">{{ header.title }}</h1>
                        <p v-if="header.subtitle" class="mt-5 text-lg text-muted text-pretty">{{ header.subtitle }}</p>
                    </header>

                    <!-- The page body is data, not markup: the block list comes
                         from the `pages` table and the renderer maps it onto
                         components. Nothing here knows which page it is. -->
                    <div class="space-y-4">
                        <page-renderer :blocks="blocks" />
                    </div>
                </div>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import SeoHead from '@/Components/SeoHead.vue';
import PageRenderer from '@/Components/Cms/PageRenderer.vue';

defineProps({
    seo: { type: Object, required: true },
    header: { type: Object, required: true },
    blocks: { type: Array, default: () => [] },
});
</script>
