<template>
    <Link v-if="href" :href="href" class="hover:text-highlighted hover:underline underline-offset-2 transition-colors"><slot /></Link>
    <span v-else><slot /></span>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: { type: String, default: null },
});
</script>
