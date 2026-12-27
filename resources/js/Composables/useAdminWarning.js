import { reactive, ref } from 'vue';
import { DETAIL_CLOSES_IN } from '@/Support/quickFill';

/** Events an admin has already been warned about, until the page is loaded again. */
const accepted = new Set();

/**
 * Asks an admin once per event before they change a tile on somebody else's.
 *
 * @param applies  getter: whether this viewer edits as an admin, not as a host
 * @param eventId  getter
 */
export function useAdminWarning({ applies, eventId }) {
    const isOpen = ref(false);
    let waiting = null;

    function guard(action) {
        if (!applies() || accepted.has(eventId())) {
            action();

            return;
        }

        waiting = action;
        isOpen.value = true;
    }

    function confirm() {
        accepted.add(eventId());
        isOpen.value = false;
        setTimeout(waiting, DETAIL_CLOSES_IN);
    }

    return reactive({ isOpen, guard, confirm });
}
