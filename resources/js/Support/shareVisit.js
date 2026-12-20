import { router } from '@inertiajs/vue3';
import { xsrfHeader } from '@/Support/csrf';

const PARAM = 'ref';
const VALUE = 'share';
const sharedKey = (eventId) => `shared-event:${eventId}`;

export function shareUrl(eventId) {
    return `${window.location.origin}/events/${eventId}?${PARAM}=${VALUE}`;
}

// The device that shared a link should not count its own visit to it.
export function markShared(eventId) {
    try {
        window.localStorage.setItem(sharedKey(eventId), '1');
    } catch (error) {
        console.error(error);
    }
}

function sharedHere(eventId) {
    try {
        return window.localStorage.getItem(sharedKey(eventId)) !== null;
    } catch {
        return false;
    }
}

/**
 * Reports a visit that came in through a shared link, then takes the marker
 * out of the address so it is not passed on when the page is copied.
 */
export async function reportShareVisit(eventId) {
    const url = new URL(window.location.href);
    if (url.searchParams.get(PARAM) !== VALUE) return;

    url.searchParams.delete(PARAM);
    // Through Inertia, which would otherwise write its own copy of the URL back.
    router.replace({ url: url.pathname + url.search + url.hash, preserveScroll: true, preserveState: true });

    if (sharedHere(eventId)) return;

    try {
        await fetch(`/events/${eventId}/share-visit`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', ...xsrfHeader() },
        });
    } catch (error) {
        console.error(error);
    }
}
