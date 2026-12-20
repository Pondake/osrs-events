<template>
    <u-button
        color="neutral"
        variant="outline"
        size="sm"
        icon="i-lucide-share-2"
        :label="iconOnly ? undefined : $t('events.share')"
        :aria-label="$t('events.share_aria')"
        :title="visits === null ? $t('events.share_aria') : transChoice('events.share_visits', visits, { count: visits })"
        @click="share"
    >
        <template v-if="visits !== null" #trailing>
            <span class="rounded-full bg-elevated px-1.5 text-xs tabular-nums text-muted">{{ visits }}</span>
        </template>
    </u-button>
</template>

<script setup>
import { onMounted } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { markShared, shareUrl } from '@/Support/shareVisit';

const props = defineProps({
    event: { type: Object, required: true },
    iconOnly: { type: Boolean, default: false },
    // How often the event was opened from a shared link; null for anyone but its hosts.
    visits: { type: Number, default: null },
});

// Nuxt UI's toast barrel crashes SSR when imported at the top (docs/ssr-gotchas.md).
let toast;
onMounted(async () => {
    const { useToast } = await import('@nuxt/ui/composables/useToast');
    toast = useToast();
});

async function share() {
    const url = shareUrl(props.event.id);
    markShared(props.event.id);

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
