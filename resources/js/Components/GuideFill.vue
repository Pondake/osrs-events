<template>
    <section class="grid gap-8 lg:grid-cols-12 lg:gap-x-12">
        <div class="lg:col-span-5 lg:self-end">
            <h2 :class="GUIDE_PROSE.title">{{ title }}</h2>
            <p :class="GUIDE_PROSE.body">{{ body }}</p>
        </div>

        <div class="lg:col-span-7 lg:col-start-6 lg:row-span-2 lg:row-start-1">
            <slot />
        </div>

        <guide-rows class="lg:col-span-5 lg:self-start" :items="items" />
    </section>
</template>

<script setup>
import GuideRows from '@/Components/GuideRows.vue';
import { GUIDE_PROSE } from '@/Support/guides';

defineProps({
    title: { type: String, required: true },
    body: { type: String, required: true },
    // { title, description }[]
    items: { type: Array, required: true },
});
</script>
