import { ref } from 'vue';

// One ref per event, shared by the strip and the page's menu, so hiding it in
// one place and bringing it back from the other agree without a reload.
const states = new Map();

/** Shared, skipped and hidden for an event's Get ready strip, kept in this browser. */
export function useLaunchpadState(eventId) {
    const key = `launchpad:${eventId}`;

    if (!states.has(key)) states.set(key, ref({}));

    const local = states.get(key);

    function load() {
        try {
            local.value = JSON.parse(localStorage.getItem(key) ?? '{}') ?? {};
        } catch (error) {
            console.error(error);
        }
    }

    function save(next, { replace = false } = {}) {
        local.value = replace ? next : { ...local.value, ...next };

        try {
            localStorage.setItem(key, JSON.stringify(local.value));
        } catch (error) {
            console.error(error);
        }
    }

    return { local, load, save };
}
