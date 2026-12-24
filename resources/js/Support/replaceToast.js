const DURATION = 5000;
const CLOSING_MS = 200;

/**
 * Shows a toast in place of the one with the same id.
 *
 * Nuxt UI's add() alone gets two cases wrong: a toast that is fading out takes
 * the new one with it, and one still on screen keeps its old timer, so the new
 * text can vanish at once. The timer only restarts when the duration changes.
 */
export function replaceToast(toast, options) {
    const shown = toast.toasts.value.find(({ id }) => id === options.id);

    if (shown?.open === false) {
        setTimeout(() => replaceToast(toast, options), CLOSING_MS);

        return;
    }

    toast.add({ duration: shown?.duration === DURATION ? DURATION + 1 : DURATION, ...options });
}
