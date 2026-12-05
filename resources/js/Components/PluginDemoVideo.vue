<template>
    <!-- Self-hosted on purpose: an embed would set third-party cookies the
         privacy page promises not to. Click to play, nothing downloads until
         then. Sound plays with it unless `audio` is off (a silent file). -->
    <figure class="space-y-2">
        <div class="relative overflow-hidden rounded-xl border border-default shadow-2xl shadow-primary/10 ring-1 ring-default">
            <video
                ref="video"
                :width="width"
                :height="height"
                :muted="!audio || muted"
                playsinline
                loop
                preload="none"
                :aria-label="$t(label)"
                class="block w-full h-auto aspect-video bg-black cursor-pointer"
                @click="toggle"
                @play="onPlay"
                @pause="playing = false"
            >
                <source v-for="url in sources" :key="url" :src="url" :type="url.endsWith('.webm') ? 'video/webm' : 'video/mp4'" />
            </video>
            <!-- The poster as an <img>, not the video's poster attribute: that
                 attribute has no srcset, so phones downloaded the 1920px file. -->
            <img
                v-if="!started"
                :src="poster"
                :srcset="posterSmall ? `${posterSmall} 960w, ${poster} ${width}w` : undefined"
                sizes="(min-width: 72rem) 72rem, 100vw"
                :width="width"
                :height="height"
                alt=""
                loading="lazy"
                decoding="async"
                class="pointer-events-none absolute inset-0 size-full object-cover"
            />

            <button
                type="button"
                :aria-label="playing ? $t('plugin.demo_pause') : $t('plugin.demo_play')"
                class="absolute flex items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                :class="playing ? 'bottom-3 left-3 size-11' : 'top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 size-16'"
                @click="toggle"
            >
                <u-icon :name="playing ? 'i-lucide-pause' : 'i-lucide-play'" :class="playing ? 'size-5' : 'size-7 ms-1'" />
            </button>
            <button
                v-if="audio"
                type="button"
                :aria-label="muted ? $t('landing.video_unmute') : $t('landing.video_mute')"
                :aria-pressed="muted"
                class="absolute bottom-3 right-16 flex size-11 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                @click="muted = !muted"
            >
                <u-icon :name="muted ? 'i-lucide-volume-x' : 'i-lucide-volume-2'" class="size-5" />
            </button>
            <button
                ref="enlargeButton"
                type="button"
                :aria-label="$t('landing.video_enlarge')"
                class="absolute bottom-3 right-3 flex size-11 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                @click="enlarge"
            >
                <u-icon name="i-lucide-maximize-2" class="size-5" />
            </button>
        </div>
        <video-lightbox
            :open="large"
            :sources="sources"
            :poster="poster"
            :width="width"
            :height="height"
            :label="$t(label)"
            :start-at="startAt"
            :audio="audio"
            v-model:muted="muted"
            @close="shrink"
        />
        <figcaption v-if="caption" class="text-xs text-muted" :class="captionClass">{{ $t(caption) }}</figcaption>
    </figure>
</template>

<script setup>
import { nextTick, ref } from 'vue';
import VideoLightbox from '@/Components/VideoLightbox.vue';
import { seekVideo } from '@/Support/video';

defineProps({
    captionClass: { type: String, default: '' },
    sources: { type: Array, default: () => ['/videos/plugin-demo-6e5be44d.webm', '/videos/plugin-demo-88fec775.mp4'] },
    poster: { type: String, default: '/videos/plugin-demo-poster-aa2ae22a.webp' },
    // A 960px-wide copy of `poster`. No default: a caller that swaps the
    // poster but inherits this would show a different video's still on phones.
    posterSmall: { type: String, default: null },
    width: { type: Number, default: 1920 },
    height: { type: Number, default: 1080 },
    audio: { type: Boolean, default: true },
    // i18n keys
    label: { type: String, default: 'plugin.demo_label' },
    caption: { type: String, default: 'plugin.demo_caption' },
});

const video = ref(null);
const enlargeButton = ref(null);
const playing = ref(false);
const started = ref(false);
const large = ref(false);
const muted = ref(false);
const startAt = ref(0);
let resume = false;

function onPlay() {
    playing.value = true;
    started.value = true;
}

function toggle() {
    const el = video.value;
    if (!el) return;
    if (el.paused) {
        el.play().catch((error) => console.error(error));
    } else {
        el.pause();
    }
}

function enlarge() {
    const el = video.value;
    resume = Boolean(el && !el.paused);
    startAt.value = el?.currentTime ?? 0;
    el?.pause();
    large.value = true;
}

// Back in the page where the large one stopped, playing again only if it was.
async function shrink(time) {
    large.value = false;
    seekVideo(video.value, time, resume);
    await nextTick();
    enlargeButton.value?.focus();
}
</script>
