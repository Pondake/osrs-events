<template>
    <img v-if="src" :src="src" alt="" class="size-8 object-contain shrink-0" loading="lazy" />
    <span v-else class="size-8 shrink-0" />
</template>

<script setup>
defineProps({
    src: { type: String, default: null },
});
</script>
