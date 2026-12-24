<template>
    <div class="space-y-3 py-2">
        <p class="text-sm text-muted">{{ $t('events.type_desc') }}</p>

        <div class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,20rem)] gap-4 items-start">
            <div class="flex flex-col gap-2" @mouseleave="hovered = null">
                <button
                    v-for="option in options"
                    :key="option.value"
                    type="button"
                    class="flex items-start gap-3 p-3 rounded-lg ring text-left transition-colors"
                    :class="cardClass(option)"
                    :disabled="option.disabled"
                    @click="form.type = option.value"
                    @mouseenter="hovered = option.value"
                    @focus="hovered = option.value"
                    @blur="hovered = null"
                >
                    <u-icon :name="option.icon" class="size-5 shrink-0 mt-0.5" :class="form.type === option.value ? 'text-primary' : 'text-muted'" />
                    <span class="min-w-0">
                        <span class="flex items-center gap-2 flex-wrap">
                            <span class="font-medium text-sm">{{ option.label }}</span>
                            <beta-badge v-if="option.beta" />
                            <u-badge v-if="option.disabled" :label="$t('events.type_unavailable')" color="neutral" variant="subtle" size="sm" />
                        </span>
                        <span class="block text-xs text-muted mt-0.5">{{ option.description }}</span>
                    </span>
                </button>
            </div>

            <figure v-if="preview || isBattle" class="w-full max-w-xs mx-auto sm:max-w-none sm:sticky sm:top-0">
                <div
                    v-if="isBattle"
                    role="img"
                    :aria-label="$t('events.type_preview_alt', { type: previewLabel })"
                    class="grid w-full aspect-[4/5] place-items-center rounded-lg bg-elevated p-2 ring ring-default"
                >
                    <sea-demo :key="String(reducedMotion)" :still="reducedMotion" inert />
                </div>
                <!-- Muted, looping and only a few seconds long, so it plays
                     on its own; someone who asked for reduced motion gets the
                     still frame. One fixed box for all four clips: a preview
                     that changed height on hover moved the option under the
                     pointer. -->
                <video
                    v-else
                    :key="preview.video"
                    :poster="preview.poster"
                    :width="preview.width"
                    :height="preview.height"
                    :aria-label="$t('events.type_preview_alt', { type: previewLabel })"
                    :autoplay="!reducedMotion"
                    muted
                    loop
                    playsinline
                    preload="metadata"
                    class="w-full aspect-[4/5] object-contain rounded-lg ring ring-default bg-elevated"
                >
                    <source :src="preview.video" type="video/webm" />
                    <source :src="preview.fallback" type="video/mp4" />
                </video>
                <figcaption class="mt-1.5 text-xs text-muted text-center">{{ $t('events.type_preview_caption', { type: previewLabel }) }}</figcaption>
            </figure>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { eventTypeMeta } from '@/Support/eventTypes';
import SeaDemo from '@/Components/Battleship/SeaDemo.vue';
import BetaBadge from '@/Components/BetaBadge.vue';

const props = defineProps({
    form: { type: Object, required: true },
});

// Board or standings only, made by tools/videos/preview.
const PREVIEWS = {
    SNAKES_LADDERS: {
        video: '/videos/preview-snakes-ladders-66b1e1f3.webm',
        fallback: '/videos/preview-snakes-ladders-360be177.mp4',
        poster: '/videos/preview-snakes-ladders-poster-ecb74a8c.webp',
        width: 640,
        height: 640,
    },
    BINGO: {
        video: '/videos/preview-bingo-10fff434.webm',
        fallback: '/videos/preview-bingo-d301f95d.mp4',
        poster: '/videos/preview-bingo-poster-06a0891f.webp',
        width: 640,
        height: 640,
    },
    SKILL_RACE: {
        video: '/videos/preview-skill-race-e2e53e57.webm',
        fallback: '/videos/preview-skill-race-bfa4478c.mp4',
        poster: '/videos/preview-skill-race-poster-21db0f45.webp',
        width: 640,
        height: 804,
    },
    DROP_RACE: {
        video: '/videos/preview-drop-race-e13d06ad.webm',
        fallback: '/videos/preview-drop-race-13dd48e3.mp4',
        poster: '/videos/preview-drop-race-poster-9f0a46dd.webp',
        width: 640,
        height: 804,
    },
};

const options = computed(() => (usePage().props?.site?.eventTypes ?? []).map((type) => ({
    value: type.value,
    label: trans(`events.type_${type.value.toLowerCase()}`),
    beta: eventTypeMeta(type.value)?.beta,
    description: trans(`events.type_${type.value.toLowerCase()}_desc`),
    icon: type.icon,
    disabled: !type.available,
})));

const hovered = ref(null);
const shown = computed(() => hovered.value ?? props.form.type);
const preview = computed(() => PREVIEWS[shown.value] ?? null);
const isBattle = computed(() => shown.value === 'BATTLESHIP');
const previewLabel = computed(() => options.value.find((o) => o.value === shown.value)?.label ?? '');

const reducedMotion = ref(false);
onMounted(() => {
    reducedMotion.value = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
});

function cardClass(option) {
    if (option.disabled) return 'ring-default opacity-50 cursor-not-allowed';

    return props.form.type === option.value
        ? 'ring-primary bg-primary/5'
        : 'ring-default hover:ring-primary/50 cursor-pointer';
}
</script>
