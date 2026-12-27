<template>
    <a
        v-if="isUrl"
        :href="supporter.link"
        target="_blank"
        rel="nofollow ugc noopener noreferrer"
        class="relative wrap-anywhere before:absolute before:-inset-x-2 before:-inset-y-4 hover:underline"
    >{{ supporter.name }}<span v-if="isClan" class="sr-only"> ({{ $t('supporters.kind_clan') }})</span></a>
    <span v-else :title="supporter.link || undefined" class="wrap-anywhere">{{ supporter.name }}<span v-if="isClan" class="sr-only"> ({{ $t('supporters.kind_clan') }})</span></span>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    supporter: { type: Object, required: true },
});

const isClan = computed(() => props.supporter.kind === 'clan');
// Only http(s) becomes a link; anything else, a javascript: scheme included, stays text.
const isUrl = computed(() => /^https?:\/\/\S+$/i.test(props.supporter.link ?? ''));
</script>
