import { ref } from 'vue';
import { xsrfHeader } from '@/Support/csrf';

/**
 * The create form's drafts, stored on the server (five per account, the
 * oldest replaced). Every failure is silent: a draft is a convenience, and
 * the form it belongs to still works without one.
 */
export function useEventDrafts() {
    const drafts = ref([]);
    const draftId = ref(null);

    async function loadDrafts() {
        try {
            const response = await fetch('/event-drafts', { headers: { Accept: 'application/json' } });

            if (!response.ok) throw new Error(`draft list failed: ${response.status}`);

            drafts.value = (await response.json()).drafts ?? [];
        } catch (error) {
            console.error(error);
            drafts.value = [];
        }
    }

    async function saveDraft({ title, type, step, data }) {
        try {
            const response = await fetch('/event-drafts', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...xsrfHeader() },
                body: JSON.stringify({ id: draftId.value, title, type, step, data }),
            });

            if (!response.ok) throw new Error(`draft save failed: ${response.status}`);

            draftId.value = (await response.json()).id ?? draftId.value;
        } catch (error) {
            console.error(error);
        }
    }

    async function discardDraft(draft) {
        drafts.value = drafts.value.filter((d) => d.id !== draft.id);
        if (draftId.value === draft.id) draftId.value = null;

        try {
            const response = await fetch(`/event-drafts/${draft.id}`, {
                method: 'DELETE',
                headers: { Accept: 'application/json', ...xsrfHeader() },
            });

            if (!response.ok) throw new Error(`draft delete failed: ${response.status}`);
        } catch (error) {
            console.error(error);
        }
    }

    return { drafts, draftId, loadDrafts, saveDraft, discardDraft };
}
