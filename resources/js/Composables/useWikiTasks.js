import { ref } from 'vue';
import { xsrfHeader } from '@/Support/csrf';

/**
 * Searching the OSRS Wiki and turning a result into a task, for every editor
 * that asks what a tile or square is about.
 *
 * @param base  getter: the event's address, `/events/{id}` or its admin twin
 */
export function useWikiTasks(base) {
    const search = ref('');
    const results = ref([]);
    const loading = ref(false);
    const importing = ref(false);
    const searched = ref(false);
    const failed = ref(false);

    let timer;
    // A slow answer for an earlier term must not replace a newer one.
    let latest = 0;

    function reset() {
        clearTimeout(timer);
        latest++;
        search.value = '';
        results.value = [];
        loading.value = false;
        searched.value = false;
        failed.value = false;
    }

    function onSearch(value) {
        clearTimeout(timer);
        latest++;
        failed.value = false;

        if (!value || value.trim().length < 2) {
            results.value = [];
            searched.value = false;
            loading.value = false;

            return;
        }

        loading.value = true;
        // Somebody else's server: one request per pause, not per keystroke.
        timer = setTimeout(() => runSearch(value.trim()), 350);
    }

    async function runSearch(term) {
        const request = latest;

        try {
            const response = await fetch(`${base()}/wiki/search?search=${encodeURIComponent(term)}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) throw new Error(`wiki search failed: ${response.status}`);

            const found = (await response.json()).results ?? [];

            if (request === latest) results.value = found;
        } catch (error) {
            console.error(error);

            if (request === latest) {
                results.value = [];
                failed.value = true;
            }
        } finally {
            if (request === latest) {
                loading.value = false;
                searched.value = true;
            }
        }
    }

    /** The task for a search result, or null when the wiki did not answer. */
    async function importTask(result) {
        importing.value = true;

        try {
            const response = await fetch(`${base()}/wiki/tasks`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...xsrfHeader() },
                body: JSON.stringify({ page_id: result.page_id, title: result.title }),
            });

            if (!response.ok) throw new Error(`wiki import failed: ${response.status}`);

            return (await response.json()).task;
        } catch (error) {
            console.error(error);
            failed.value = true;

            return null;
        } finally {
            importing.value = false;
        }
    }

    return { search, results, loading, importing, searched, failed, onSearch, importTask, reset };
}
