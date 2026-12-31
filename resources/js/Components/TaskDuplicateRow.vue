<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
        <task-icon :src="task.icon_url" />
        <div class="min-w-0 flex-1 ">
            <p class="font-medium wrap-break-word">{{ task.title }}</p>
            <p class="text-xs text-muted">
                <template v-if="reason">{{ reason }} · </template>{{ $tChoice('admin.task_uses', task.uses, { count: task.uses }) }}
            </p>
        </div>
        <div v-if="$slots.default" class="flex flex-wrap items-center gap-1 max-sm:order-last max-sm:w-full max-sm:pl-11">
            <slot />
        </div>
        <div class="flex items-center gap-1 shrink-0">
            <a
                v-if="task.wiki_url"
                :href="task.wiki_url"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center justify-center text-muted hover:text-primary transition-colors p-1.5 max-sm:min-h-11 max-sm:min-w-11"
                :title="$t('tile_editor.open_wiki_page')"
                :aria-label="$t('tile_editor.open_wiki_page')"
            >
                <u-icon name="i-lucide-external-link" class="size-4" />
            </a>
            <u-button icon="i-lucide-pencil" size="xs" color="neutral" variant="ghost" class="max-sm:min-h-11 max-sm:min-w-11 justify-center" :aria-label="$t('common.edit')" @click="$emit('edit')" />
        </div>
    </div>
</template>

<script setup>
import TaskIcon from '@/Components/TaskIcon.vue';

defineProps({
    task: { type: Object, required: true },
    reason: { type: String, default: null },
});

defineEmits(['edit']);
</script>
