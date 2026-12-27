<template>
    <u-modal v-model:open="warning.isOpen" :title="$t('events.admin_edit_title')" :ui="{ content: 'sm:max-w-md', footer: 'justify-end gap-2' }">
        <template #body>
            <p class="text-sm">{{ $t('events.admin_edit_desc') }}</p>
        </template>
        <template #footer>
            <u-button color="neutral" variant="outline" :label="$t('common.cancel')" @click="warning.isOpen = false" />
            <u-button color="warning" icon="i-lucide-pencil" :label="$t('events.admin_edit_confirm')" @click="warning.confirm()" />
        </template>
    </u-modal>
</template>

<script setup>
defineProps({
    /** What useAdminWarning() returned. */
    warning: { type: Object, required: true },
});
</script>
