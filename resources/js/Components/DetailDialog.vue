<template>
    <!-- Laid out like QuickFillPanel's sheet: the two take turns on one tile. -->
    <u-drawer
        v-if="isPhone"
        v-model:open="isOpen"
        :title="title"
        :dismissible="dismissible"
        :handle="false"
        close
        :ui="{
            content: 'rounded-t-xl overflow-hidden',
            container: 'p-0 gap-0 min-h-0 overflow-hidden',
            header: 'shrink-0 pl-4 pr-1.5 py-1.5 border-b border-default',
            body: 'min-h-0 overflow-y-auto overscroll-contain p-4',
            footer: 'shrink-0 flex-row items-center px-2 py-2 border-t border-default',
        }"
    >
        <template #body><slot name="body" /></template>
        <template #footer><slot name="footer" /></template>
    </u-drawer>
    <u-modal v-else v-model:open="isOpen" :title="title" :dismissible="dismissible">
        <template #body><slot name="body" /></template>
        <template #footer><slot name="footer" /></template>
    </u-modal>
</template>

<script setup>
import { usePhone } from '@/Composables/usePhone';

/** A dialog that is a drawer from the bottom edge on a phone. */
defineProps({
    title: { type: String, default: '' },
    dismissible: { type: Boolean, default: true },
});

const isOpen = defineModel('open', { type: Boolean, default: false });
const isPhone = usePhone();
</script>
