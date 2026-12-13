<template>
    <div class="rounded-lg ring ring-primary/40 bg-primary/5 px-3 py-2.5 mb-4">
        <p class="text-sm font-medium text-highlighted flex items-center gap-2">
            <u-icon name="i-lucide-file-pen-line" class="size-4 text-primary shrink-0" />
            {{ heading }}
        </p>
        <p class="text-xs text-muted mt-0.5">{{ $t('events.drafts_desc') }}</p>

        <ul class="mt-2 divide-y divide-default">
            <li v-for="draft in drafts" :key="draft.id" class="flex items-center gap-2 py-1.5">
                <u-icon v-if="typeMeta(draft.type)" :name="typeMeta(draft.type).icon" class="size-4 text-muted shrink-0" />
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium truncate">{{ draft.title }}</span>
                    <span class="block text-xs text-muted">{{ $t('events.draft_saved', { when: relativeTime(draft.updated_at) }) }}</span>
                </span>
                <u-button size="sm" color="primary" variant="soft" :label="$t('events.draft_resume')" @click="$emit('resume', draft)" />
                <u-button
                    size="sm"
                    color="neutral"
                    variant="ghost"
                    icon="i-lucide-trash-2"
                    :aria-label="$t('events.draft_discard', { title: draft.title })"
                    @click="$emit('discard', draft)"
                />
            </li>
        </ul>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { transChoice } from 'laravel-vue-i18n';
import { relativeTime } from '@/Support/board';
import { eventTypeMeta as typeMeta } from '@/Support/eventTypes';

const props = defineProps({
    drafts: { type: Array, required: true },
});

const heading = computed(() => transChoice('events.drafts_found', props.drafts.length, { count: props.drafts.length }));

defineEmits(['resume', 'discard']);
</script>
