<template>
    <u-alert
        color="error"
        variant="subtle"
        icon="i-lucide-trash-2"
        orientation="horizontal"
        :title="$t('events.deleted_title', { when: formatDate(event.deleted_at, 'long') })"
        :description="event.purge_at ? $t('events.deleted_purge', { when: formatDate(event.purge_at, 'long') }) : undefined"
        :ui="{ root: 'max-sm:flex-wrap' }"
    >
        <template #actions>
            <u-button
                color="error"
                variant="solid"
                size="sm"
                icon="i-lucide-undo-2"
                :label="$t('events.deleted_restore')"
                :loading="restoring"
                @click="restore"
            />
        </template>
    </u-alert>
</template>

<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { formatDate } from '@/Support/board';

const props = defineProps({
    event: { type: Object, required: true },
});

const restoring = ref(false);

function restore() {
    restoring.value = true;

    router.post(`/events/${props.event.id}/restore`, {}, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => { restoring.value = false; },
    });
}
</script>
