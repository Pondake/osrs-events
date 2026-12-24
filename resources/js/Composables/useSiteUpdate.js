import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, onMounted } from 'vue';
import { replaceToast } from '@/Support/replaceToast';
import { createUpdateWait, planFor, siteIsUp } from '@/Support/siteUpdate';

const TOAST_ID = 'site-update';
export const STREAM_LOST = 'app:stream-lost';

/**
 * A deploy answers every request with the 503 page. Inertia shows a page it
 * did not expect in a full-screen dialog, where the page's own reload does not
 * work. This shows a toast instead and picks up where the visitor was.
 */
export function useSiteUpdate() {
    let toast = null;
    let visit = null;
    let typed = false;

    const WAITING = {
        open: 'errors.update_opens',
        retry: 'errors.update_not_saved',
        refresh: 'errors.updating_note',
    };

    function notify(options) {
        if (toast) replaceToast(toast, { id: TOAST_ID, duration: 0, ...options });
    }

    const wait = createUpdateWait({
        onWaiting: ({ kind }) => notify({
            title: trans('errors.updating_heading'),
            description: trans(hasWork() && kind === 'refresh' ? 'errors.update_wait' : WAITING[kind]),
            icon: 'i-lucide-loader-circle',
            color: 'primary',
            ui: { icon: 'animate-spin' },
        }),
        onBack: ({ kind, url }) => {
            if (kind === 'open') return open(url);
            if (kind === 'refresh' && ! hasWork()) return window.location.reload();

            notify({
                title: trans('errors.update_done'),
                description: trans(kind === 'retry' ? 'errors.update_try_again' : 'errors.update_reload_hint'),
                icon: 'i-lucide-circle-check',
                color: 'success',
                ui: { icon: '' },
                actions: kind === 'retry' ? undefined : [{ label: trans('errors.update_reload'), onClick: () => window.location.reload() }],
            });
        },
    });

    // Reloading now would throw away what somebody is filling in.
    function hasWork() {
        return typed || document.querySelector('[role="dialog"][data-state="open"]') !== null;
    }

    function open(url) {
        const [target, current] = [url, window.location.href].map((href) => href.split('#')[0]);

        // Assigning the address the page is already on only scrolls to its hash.
        if (target === current) window.location.reload();
        else window.location.assign(url);
    }

    function onInput() {
        typed = true;
    }

    async function onStreamLost() {
        if (! await siteIsUp()) wait(planFor(null));
    }

    const stops = [];

    onMounted(async () => {
        stops.push(
            router.on('start', (event) => {
                if (! event.detail.visit.async && ! event.detail.visit.prefetch) visit = event.detail.visit;
            }),
            router.on('finish', (event) => {
                if (! event.detail.visit.async && ! event.detail.visit.prefetch) visit = null;
            }),
            router.on('navigate', () => { typed = false; }),
            router.on('httpException', (event) => {
                const { status, headers } = event.detail.response;

                if (status !== 503 || headers['x-inertia']) return;

                event.preventDefault();
                wait(planFor(visit));
            }),
        );
        document.addEventListener('input', onInput);
        window.addEventListener(STREAM_LOST, onStreamLost);

        // Imported on demand: '@nuxt/ui/composables' cannot load during SSR (see AppRoot.vue).
        const { useToast } = await import('@nuxt/ui/composables/useToast');
        toast = useToast();
    });

    onBeforeUnmount(() => {
        stops.forEach((stop) => stop());
        document.removeEventListener('input', onInput);
        window.removeEventListener(STREAM_LOST, onStreamLost);
    });
}
