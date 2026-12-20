import { router } from '@inertiajs/vue3';
import { useEventStream } from '@/Composables/useEventStream';

/**
 * Keeps an admin page current while it is open: the stream only says that
 * something changed, and the page reloads the listed props for its own URL.
 */
export function useAdminLive(page, only) {
    let version = null;

    useEventStream({
        url: () => `/admin/stream/${page}`,
        event: 'changed',
        onMessage: (payload) => {
            // The first message on a page that was just rendered is the state
            // already shown; a tab coming back from the background compares
            // against what it had.
            if (version !== null && payload.version !== version) {
                router.reload({ only, onError: (errors) => console.error(errors) });
            }
            version = payload.version;
        },
    });
}
