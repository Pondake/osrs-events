<template>
    <div class="fixed right-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-40" :class="{ 'max-sm:hidden': hideOnPhone }">
        <u-popover :content="{ side: 'top', align: 'end', sideOffset: 8 }" :ui="{ content: 'w-72 p-4' }">
            <u-button
                color="neutral"
                variant="outline"
                icon="i-lucide-life-buoy"
                class="size-12 justify-center rounded-full bg-default shadow-lg"
                :aria-label="$t('support.button')"
            />

            <template #content>
                <p class="font-semibold text-highlighted">{{ $t('support.title') }}</p>
                <p class="mt-1 text-sm text-muted leading-relaxed">{{ $t('support.body') }}</p>
                <u-button
                    :href="url"
                    target="_blank"
                    rel="noopener noreferrer"
                    icon="i-simple-icons-discord"
                    class="mt-3 w-full justify-center min-h-11"
                    :label="$t('support.cta')"
                />
            </template>
        </u-popover>
    </div>
</template>

<script setup>
defineProps({
    url: { type: String, required: true },
    hideOnPhone: { type: Boolean, default: false },
});
</script>
