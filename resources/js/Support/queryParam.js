import { router } from '@inertiajs/vue3';

/**
 * Drops a query parameter from the address bar. Through Inertia, not
 * history.replaceState alone: Inertia keeps its own copy of the URL and
 * writes it back on its next history update.
 */
export function dropQueryParam(name) {
    const url = new URL(window.location.href);

    if (!url.searchParams.has(name)) return;

    url.searchParams.delete(name);
    router.replace({ url: url.pathname + url.search + url.hash, preserveScroll: true, preserveState: true, preserveFlash: true });
}

/** Reads a one-off query parameter and drops it, so a reload doesn't act on it again. */
export function takeQueryParam(name) {
    const value = new URL(window.location.href).searchParams.get(name);

    if (value !== null) dropQueryParam(name);

    return value;
}
