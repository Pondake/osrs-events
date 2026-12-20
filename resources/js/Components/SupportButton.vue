<template>
    <div
        class="fixed right-4 bottom-[max(1rem,env(safe-area-inset-bottom))] z-40 transition-opacity"
        :class="{ 'max-sm:hidden': hideOnPhone, 'max-sm:pointer-events-none max-sm:opacity-0': !scrolled }"
    >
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
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
    url: { type: String, required: true },
    hideOnPhone: { type: Boolean, default: false },
});

// On a phone the button sits over the hero's buttons until the visitor
// scrolls; a page too short to scroll shows it straight away.
const scrolled = ref(false);
const onScroll = () => {
    const scrollable = document.documentElement.scrollHeight - window.innerHeight;
    scrolled.value = window.scrollY > 200 || scrollable < 200;
};

onMounted(() => {
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));
</script>
