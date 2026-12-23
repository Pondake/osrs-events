<template>
    <u-alert
        color="error"
        variant="solid"
        icon="i-lucide-trash-2"
        :title="$t('events.deleted_title', { when: formatDate(deletedAt, 'long') })"
    />
</template>

<script setup>
import { formatDate } from '@/Support/board';

defineProps({
    deletedAt: { type: String, required: true },
});
</script>
