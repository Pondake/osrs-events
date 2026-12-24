import { computed, onBeforeUnmount, ref } from 'vue';

export const REPLAY_SPEEDS = [1, 2, 4];

/**
 * Plays a list of recorded steps back one at a time, in order.
 *
 * `onStep` runs for each step as it is reached while playing; `onSeek` runs
 * when the position jumps (start, restart, the slider) and has to rebuild
 * the state from the first `count` steps without animating them. `onEnd`
 * runs once per replay, when it has played through to the last step.
 */
export function useReplay({ stepMs, keyOf, onStep, onSeek, onEnd = null }) {
    const all = ref([]);
    const steps = ref([]);
    // Who to follow; empty follows everyone.
    const only = ref([]);
    const index = ref(0);
    const playing = ref(false);
    const active = ref(false);
    const speed = ref(1);
    let timer = null;
    let ended = false;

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

        if (finished.value && !ended) {
            ended = true;
            playing.value = false;
            timer = setTimeout(() => onEnd?.(), stepMs / speed.value);

            return;
        }

        schedule();
    }

    function seek(count) {
        clearTimeout(timer);
        index.value = Math.max(0, Math.min(total.value, count));
        onSeek(index.value);
        schedule();
    }

    function start(list) {
        all.value = list.map((step, order) => ({ ...step, order }));
        steps.value = all.value;
        only.value = [];
        active.value = true;
        ended = false;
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

    // Keeps the moment the replay is at, so following someone else does not restart it.
    function setOnly(ids) {
        const reached = current.value?.order ?? -1;

        only.value = ids;
        steps.value = ids.length ? all.value.filter((step) => ids.includes(keyOf(step))) : all.value;
        seek(steps.value.filter((step) => step.order <= reached).length);
    }

    function toggleOnly(id) {
        setOnly(only.value.includes(id) ? only.value.filter((other) => other !== id) : [...only.value, id]);
    }

    function setSpeed(value) {
        speed.value = value;
        schedule();
    }

    function close() {
        clearTimeout(timer);
        playing.value = false;
        active.value = false;
        all.value = [];
        steps.value = [];
        only.value = [];
        index.value = 0;
    }

    onBeforeUnmount(() => clearTimeout(timer));

    return { all, steps, only, index, total, current, playing, active, speed, start, toggle, seek, setOnly, toggleOnly, setSpeed, close };
}
