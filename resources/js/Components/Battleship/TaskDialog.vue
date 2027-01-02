<template>
    <detail-dialog v-model:open="isOpen" :title="title">
        <template #body>
            <task-summary :square="square" />
            <u-button
                v-if="square.task?.wiki_url"
                class="mt-4"
                size="sm"
                color="neutral"
                variant="outline"
                trailing-icon="i-lucide-external-link"
                :href="square.task.wiki_url"
                target="_blank"
                rel="noopener noreferrer"
                :label="$t('battleship.wiki')"
            />
        </template>
        <template #footer>
            <div class="flex w-full items-center justify-between gap-2">
                <u-button v-if="canEdit" icon="i-lucide-pencil" color="neutral" variant="ghost" :label="$t('common.edit')" @click="emit('edit')" />
                <u-button color="neutral" variant="ghost" class="ms-auto" :label="$t('common.close')" @click="isOpen = false" />
            </div>
        </template>
    </detail-dialog>
</template>

<script setup>
import DetailDialog from '@/Components/DetailDialog.vue';
import TaskSummary from '@/Components/Battleship/TaskSummary.vue';

/** One task of a battle that has not started, to read. */
defineProps({
    square: { type: Object, required: true },
    title: { type: String, required: true },
    canEdit: { type: Boolean, default: false },
});

const emit = defineEmits(['edit']);

const isOpen = defineModel('open', { type: Boolean, default: false });
</script>
