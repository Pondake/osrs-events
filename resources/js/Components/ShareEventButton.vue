<template>
    <u-button
        color="neutral"
        variant="outline"
        size="sm"
        icon="i-lucide-share-2"
        :label="iconOnly ? undefined : $t('events.share')"
        :aria-label="$t('events.share_aria')"
        :title="$t('events.share_aria')"
        @click="share"
    />
</template>

<script setup>
import { onMounted } from 'vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    event: { type: Object, required: true },
    iconOnly: { type: Boolean, default: false },
});

// Nuxt UI's toast barrel crashes SSR when imported at the top (docs/ssr-gotchas.md).
let toast;
onMounted(async () => {
    const { useToast } = await import('@nuxt/ui/composables/useToast');
    toast = useToast();
});

async function share() {
    const url = `${window.location.origin}/events/${props.event.id}`;

    if (typeof navigator.share === 'function') {
        try {
            await navigator.share({ title: props.event.title, url });
        } catch (error) {
            // Closing the share sheet rejects with AbortError; that is not a failure.
            if (error?.name !== 'AbortError') console.error(error);
        }

        return;
    }

    try {
        await navigator.clipboard.writeText(url);
        toast?.add({ id: 'event-share-copied', title: trans('events.share_copied'), color: 'success' });
    } catch (error) {
        console.error(error);
        toast?.add({ id: 'event-share-copied-error', title: trans('errors.copy_failed'), color: 'error' });
    }
}
</script>
