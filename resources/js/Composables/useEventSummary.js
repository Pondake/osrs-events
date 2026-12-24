import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

/** The summary of a finished event, fetched the first time somebody asks for it. */
export function useEventSummary(props) {
    const summary = ref(null);
    const isOpen = ref(false);
    const loading = ref(false);
    let request = null;

    function load() {
        request ??= new Promise((resolve) => {
            loading.value = true;
            router.reload({
                only: ['summary'],
                preserveUrl: true,
                onSuccess: () => {
                    summary.value = props.summary;
                },
                onError: (errors) => console.error(errors),
                onFinish: () => {
                    loading.value = false;
                    if (!summary.value) request = null;
                    resolve(summary.value);
                },
            });
        });

        return request;
    }

    async function show() {
        if (await load()) isOpen.value = true;
    }

    return { summary, isOpen, loading, load, show };
}
