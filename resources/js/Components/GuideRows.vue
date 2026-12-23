<template>
    <ul class="divide-y divide-default">
        <li v-for="(item, index) in items" :key="item.title" class="flex items-center gap-5 py-5 first:pt-0 last:pb-0 sm:gap-6">
            <div v-if="$slots.visual" class="shrink-0" aria-hidden="true">
                <slot name="visual" :item="item" :index="index" />
            </div>
            <div>
                <h3 class="font-sans! text-base font-semibold text-highlighted">{{ item.title }}</h3>
                <p class="mt-1 text-muted text-pretty">{{ item.description }}</p>
            </div>
        </li>
    </ul>
</template>

<script setup>
defineProps({
    // { title, description }[]
    items: { type: Array, required: true },
});
</script>
