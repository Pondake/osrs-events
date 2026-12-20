import { computed, onBeforeUnmount, ref } from 'vue';

export const REPLAY_SPEEDS = [1, 2, 4];

/**
 * Plays a list of recorded steps back one at a time, in order.
 *
 * `onStep` runs for each step as it is reached while playing; `onSeek` runs
 * when the position jumps (start, restart, the slider) and has to rebuild
 * the state from the first `count` steps without animating them.
 */
export function useReplay({ stepMs, onStep, onSeek }) {
    const steps = ref([]);
    const index = ref(0);
    const playing = ref(false);
    const active = ref(false);
    const speed = ref(1);
    let timer = null;

    const total = computed(() => steps.value.length);
    const current = computed(() => steps.value[index.value - 1] ?? null);
    const finished = computed(() => index.value >= total.value);

    function schedule(delay = stepMs) {
        clearTimeout(timer);
        if (!playing.value) return;

        if (finished.value) {
            playing.value = false;

            return;
        }

        timer = setTimeout(advance, delay / speed.value);
    }

    function advance() {
        const step = steps.value[index.value];
        index.value++;
        onStep(step, index.value);
        schedule();
    }

    function seek(count) {
        index.value = Math.max(0, Math.min(total.value, count));
        onSeek(index.value);
        schedule();
    }

    function start(list) {
        steps.value = list;
        active.value = true;
        playing.value = true;
        seek(0);
    }

    function toggle() {
        if (playing.value) {
            playing.value = false;
            clearTimeout(timer);

            return;
        }

        playing.value = true;
        if (finished.value) {
            seek(0);
        } else {
            schedule(stepMs / 3);
        }
    }

    function setSpeed(value) {
        speed.value = value;
        schedule();
    }

    function close() {
        clearTimeout(timer);
        playing.value = false;
        active.value = false;
        steps.value = [];
        index.value = 0;
    }

    onBeforeUnmount(() => clearTimeout(timer));

    return { steps, index, total, current, playing, active, speed, start, toggle, seek, setSpeed, close };
}
