<template>
    <figure>
        <div class="relative">
            <span v-if="corners" class="osrs-corners" aria-hidden="true" />
            <!-- A silent loop that behaves like a moving picture: `src` is its
                 poster, it only starts once scrolled into view, and it never
                 starts for someone who asked for reduced motion. -->
            <div v-if="videos.length" class="relative">
                <video
                    ref="video"
                    :poster="src"
                    :width="width"
                    :height="height"
                    :aria-label="alt"
                    muted
                    loop
                    playsinline
                    preload="none"
                    class="ring ring-default w-full h-auto cursor-pointer"
                    :class="{ 'rounded-lg': !corners }"
                    @click="toggle"
                    @play="playing = true"
                    @pause="playing = false"
                >
                    <source v-for="url in videos" :key="url" :src="url" :type="url.endsWith('.webm') ? 'video/webm' : 'video/mp4'" />
                </video>
                <!-- Moving for more than five seconds, so it gets a pause. A
                     pause by hand sticks: scrolling away and back does not undo it. -->
                <button
                    type="button"
                    :aria-label="playing ? $t('landing.video_pause') : $t('landing.video_play')"
                    class="absolute bottom-2 left-2 flex size-11 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                    @click="toggle"
                >
                    <u-icon :name="playing ? 'i-lucide-pause' : 'i-lucide-play'" :class="playing ? 'size-5' : 'size-5 ms-0.5'" />
                </button>
                <button
                    ref="enlargeButton"
                    type="button"
                    :aria-label="$t('landing.video_enlarge')"
                    class="absolute bottom-2 right-2 flex size-11 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur-sm cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                    @click="enlarge"
                >
                    <u-icon name="i-lucide-maximize-2" class="size-5" />
                </button>
                <video-lightbox
                    :open="large"
                    :sources="videos"
                    :poster="src"
                    :width="width"
                    :height="height"
                    :label="alt"
                    :start-at="startAt"
                    @close="shrink"
                />
            </div>

            <!-- `width`/`height` are the file's own pixel size, not a display
                 size: the class below still scales the image to its column. They
                 are here so the browser knows the aspect ratio before the file
                 arrives and keeps the space, instead of shifting the text under
                 it once a lazily loaded screenshot lands. -->
            <img
                v-else
                :src="src"
                :alt="alt"
                :width="width"
                :height="height"
                class="ring ring-default w-full"
                :class="[corners ? '' : 'rounded-lg', crop ? `${crop} object-cover object-top` : 'h-auto']"
                loading="lazy"
            />
        </div>

        <figcaption v-if="caption" class="text-xs text-muted text-center mt-2">{{ caption }}</figcaption>
    </figure>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import VideoLightbox from '@/Components/VideoLightbox.vue';
import { seekVideo } from '@/Support/video';

defineProps({
    src: { type: String, required: true },
    // The file's own size, so a lazily loaded image keeps its space.
    width: { type: Number, default: null },
    height: { type: Number, default: null },
    alt: { type: String, required: true },
    caption: { type: String, default: null },
    // Video sources (webm first, mp4 as fallback); `src` becomes the poster.
    videos: { type: Array, default: () => [] },
    corners: { type: Boolean, default: false },
    // An aspect class: shows the top of a screenshot too tall to show whole.
    crop: { type: String, default: null },
});

const video = ref(null);
const playing = ref(false);
const enlargeButton = ref(null);
const large = ref(false);
const startAt = ref(0);
let observer = null;
let heldByHand = false;

function play() {
    video.value?.play().catch((error) => console.error(error));
}

function toggle() {
    if (!video.value) return;
    if (video.value.paused) {
        heldByHand = false;
        play();
    } else {
        heldByHand = true;
        video.value.pause();
    }
}

function enlarge() {
    startAt.value = video.value?.currentTime ?? 0;
    video.value?.pause();
    large.value = true;
}

// The small loop carries on from where the large one was, unless paused by hand.
async function shrink(time) {
    large.value = false;
    seekVideo(video.value, time, !heldByHand && !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches);
    await nextTick();
    enlargeButton.value?.focus();
}

onMounted(() => {
    if (!video.value || window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return;

    observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting && !heldByHand) {
            play();
        } else if (!entry.isIntersecting) {
            video.value.pause();
        }
    }, { threshold: 0.25 });
    observer.observe(video.value);
});

onBeforeUnmount(() => observer?.disconnect());
</script>
