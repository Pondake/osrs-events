<template>
    <!-- iOS ignores a page setting a video's volume, so the slider only shows
         where there is a fine pointer; touch gets the mute button alone. -->
    <div class="flex items-center rounded-full bg-black/60 text-white backdrop-blur-sm">
        <input
            type="range"
            min="0"
            max="1"
            step="0.05"
            :value="muted ? 0 : volume"
            :aria-label="$t('landing.video_volume')"
            :aria-valuetext="`${Math.round((muted ? 0 : volume) * 100)}%`"
            class="ms-3 hidden h-11 w-16 cursor-pointer appearance-none bg-transparent focus-visible:outline-none pointer-fine:block sm:w-20
                [&::-webkit-slider-runnable-track]:h-1.5 [&::-webkit-slider-runnable-track]:rounded-full [&::-webkit-slider-runnable-track]:bg-(image:--track)
                [&::-webkit-slider-thumb]:-mt-[5px] [&::-webkit-slider-thumb]:size-4 [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:bg-primary [&::-webkit-slider-thumb]:shadow
                focus-visible:[&::-webkit-slider-thumb]:ring-2 focus-visible:[&::-webkit-slider-thumb]:ring-white
                [&::-moz-range-track]:h-1.5 [&::-moz-range-track]:rounded-full [&::-moz-range-track]:bg-white/25
                [&::-moz-range-progress]:h-1.5 [&::-moz-range-progress]:rounded-full [&::-moz-range-progress]:bg-primary
                [&::-moz-range-thumb]:size-4 [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:border-0 [&::-moz-range-thumb]:bg-primary
                focus-visible:[&::-moz-range-thumb]:ring-2 focus-visible:[&::-moz-range-thumb]:ring-white"
            :style="{ '--track': `linear-gradient(to right, var(--ui-primary) ${percent}%, rgb(255 255 255 / 0.25) ${percent}%)` }"
            @input="setVolume"
        />
        <button
            type="button"
            :aria-label="silent ? $t('landing.video_unmute') : $t('landing.video_mute')"
            :aria-pressed="silent"
            class="flex size-11 shrink-0 items-center justify-center rounded-full cursor-pointer transition hover:bg-primary hover:text-inverted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            @click="toggleMute"
        >
            <u-icon :name="icon" class="size-5" />
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { useVideoSound } from '@/Composables/useVideoSound';

const { volume, muted } = useVideoSound();

const silent = computed(() => muted.value || volume.value === 0);
const percent = computed(() => (muted.value ? 0 : volume.value * 100));
const icon = computed(() => {
    if (silent.value) return 'i-lucide-volume-x';
    return volume.value < 0.5 ? 'i-lucide-volume-1' : 'i-lucide-volume-2';
});

function setVolume(event) {
    volume.value = Number(event.target.value);
    muted.value = volume.value === 0;
}

// Unmuting from a slider dragged to zero would stay silent, so it comes back audible.
function toggleMute() {
    if (silent.value) {
        muted.value = false;
        if (volume.value === 0) volume.value = 0.6;
    } else {
        muted.value = true;
    }
}
</script>
