import { onMounted, ref, watch } from 'vue';

const KEY = 'video-sound';

// Shared by every player on the page, so muting one mutes the lightbox too.
// Only ever changed in the browser, so the server render always sees the defaults.
const volume = ref(0.6);
const muted = ref(false);
let loaded = false;

function load() {
    loaded = true;
    try {
        const saved = JSON.parse(localStorage.getItem(KEY) ?? 'null');
        if (Number.isFinite(saved?.volume)) volume.value = Math.min(1, Math.max(0, saved.volume));
        if (typeof saved?.muted === 'boolean') muted.value = saved.muted;
    } catch (error) {
        console.error(error);
    }
    watch([volume, muted], () => {
        try {
            localStorage.setItem(KEY, JSON.stringify({ volume: volume.value, muted: muted.value }));
        } catch (error) {
            console.error(error);
        }
    });
}

export function useVideoSound() {
    onMounted(() => {
        if (!loaded) load();
    });
    return { volume, muted };
}
