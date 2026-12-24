import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { STREAM_LOST } from '@/Composables/useSiteUpdate';

/**
 * Subscribes to an event's live channel.
 *
 * Extracted once a second page needed it — the connection handling is
 * identical for every event type and only the message name and what to do
 * with the payload differ. Three copies of the reconnect-and-staleness logic
 * would be three places to get it subtly wrong.
 *
 * EventSource rather than a WebSocket: nothing on these pages sends anything
 * back, so a return channel would be a second service to run for no gain. The
 * browser reconnects on its own, including after the server closes the stream
 * on its own timer — see EventStreamController.
 *
 * @param {object} options
 * @param {() => string|null} options.url        where to connect, or null not to
 * @param {string} options.event                 the SSE event name to listen for
 * @param {(payload: object) => void} options.onMessage
 */
export function useEventStream({ url, event, onMessage }) {
    // Whether a channel was opened at all (it isn't for a finished event, or
    // where EventSource doesn't exist), and whether it has stopped keeping up.
    const streaming = ref(false);
    const stale = ref(false);
    const page = usePage();

    let source = null;
    let staleTimer = null;
    let target = null;
    let stopListening = null;

    // The event's own details as a hash. Every channel sends one, and sends
    // the details alongside it — see the note on applyEventVersion for why
    // the page no longer asks the server for them.
    let eventVersion = null;

    // The server ends every stream after ~45 seconds by design, so a
    // disconnect is the normal case rather than a fault. Flipping the
    // indicator the instant one happens would report a problem roughly every
    // 45 seconds while the page is working perfectly — so a disconnect only
    // counts once a reconnect has failed to land within this window.
    const STALE_AFTER_MS = 6000;

    function markLive() {
        clearTimeout(staleTimer);
        staleTimer = null;
        stale.value = false;
    }

    function startStaleTimer() {
        if (staleTimer !== null) return;

        staleTimer = setTimeout(() => {
            stale.value = true;
            console.error('Event stream went stale', { url: target, event });
        }, STALE_AFTER_MS);
    }

    // A visit that just returned props means the page is current, even if the
    // stream stalled while that request held the worker. The grace period
    // restarts, so a stream that stays down still turns amber.
    function onVisitSuccess() {
        if (!source) return;

        markLive();
        if (source.readyState !== EventSource.OPEN) startStaleTimer();
    }

    function connect() {
        if (source || !target) return;

        streaming.value = true;
        source = new EventSource(target);

        source.addEventListener('open', markLive);

        source.addEventListener(event, (message) => {
            try {
                const payload = JSON.parse(message.data);

                onMessage(payload);
                applyEventVersion(payload.event_version);
                markLive();
            } catch (error) {
                console.error(error);
            }
        });

        // Fires on every disconnect, the scheduled one included. EventSource
        // reconnects by itself, so this starts a grace period rather than
        // tearing anything down.
        source.addEventListener('error', (error) => {
            // CLOSED means EventSource has given up and will not retry —
            // the only case here that is actually a fault. CONNECTING is the
            // scheduled 45-second turnover reconnecting, and logging that
            // put an error in the console every 45 seconds of a healthy
            // page, which is how a real failure gets missed.
            if (source?.readyState === EventSource.CLOSED) {
                console.error(error);
                window.dispatchEvent(new CustomEvent(STREAM_LOST));
            }

            startStaleTimer();
        });
    }

    /**
     * Pick up props the stream cannot carry, when the event was edited.
     *
     * The event's own details ride along in the payload, so the page applies
     * those itself and this is only for the rest — whether the viewer may
     * edit it, whose team they are on, a host's review queue. Those are per
     * viewer, and a public channel shared by everyone watching can never
     * carry them.
     *
     * This costs a request, and on a single-worker dev server that request
     * queues behind the very stream that triggered it — measured at 29
     * seconds. Which is exactly why the details themselves are no longer
     * fetched this way: what the page shows is already in hand by the time
     * this fires.
     *
     * `preserveScroll` and `preserveState` because it fires while somebody is
     * reading: jumping them to the top or closing what they had open would be
     * a far bigger interruption than the change itself.
     */
    function applyEventVersion(version) {
        if (!version) return;

        if (eventVersion === null) {
            eventVersion = version;

            return;
        }

        if (version === eventVersion) return;

        eventVersion = version;

        const wasHost = page.props.canEdit;

        router.reload({
            preserveScroll: true,
            preserveState: true,
            onSuccess: (fresh) => {
                const isHost = fresh.props.canEdit;

                if (typeof wasHost === 'boolean' && typeof isHost === 'boolean' && wasHost !== isHost) {
                    announceRoleChange(isHost);
                }
            },
        });
    }

    // Imported on demand: '@nuxt/ui/composables' cannot load during SSR (see AppRoot.vue).
    async function announceRoleChange(isHost) {
        try {
            const { useToast } = await import('@nuxt/ui/composables/useToast');

            useToast().add({
                id: 'event-role-changed',
                title: trans(isHost ? 'events.now_host' : 'events.no_longer_host'),
                color: isHost ? 'success' : 'neutral',
                icon: isHost ? 'i-lucide-shield-check' : 'i-lucide-shield-off',
            });
        } catch (error) {
            console.error(error);
        }
    }

    function disconnect() {
        // Without this the browser keeps reconnecting to a page nobody is on,
        // and every reconnect takes a PHP worker for 45 seconds.
        clearTimeout(staleTimer);
        staleTimer = null;
        source?.close();
        source = null;

        // And the page stops claiming to be live, because it is not. The
        // indicator said "Updating live" on a backgrounded tab for as long
        // as this method existed — which is the one state where it is
        // definitely wrong, and the state a tab spends most of its life in.
        streaming.value = false;
    }

    /**
     * A backgrounded tab drops its connection and picks it up again on
     * return.
     *
     * A held stream is not free at either end. The server keeps a PHP worker
     * for the life of it, so a viewer who left the tab open yesterday costs
     * exactly as much as one watching. And a browser will only hold so many
     * connections to one origin — measured here, a second stream to the same
     * origin does not connect at all while the first is open, and ordinary
     * requests from that tab stall behind it. Someone with the site open in
     * three tabs was starving the two they were not looking at.
     *
     * Nothing is missed by dropping it: the channel sends a full snapshot
     * rather than a diff, and the reconnect carries no Last-Event-ID, so the
     * first thing a returning tab gets is current state.
     */
    function onVisibilityChange() {
        if (document.visibilityState === 'hidden') {
            disconnect();
            // Not stale — deliberately disconnected. Saying otherwise would
            // put a warning on a tab that is working exactly as intended.
            stale.value = false;

            return;
        }

        connect();
    }

    onMounted(() => {
        // Guarded: SSR has no EventSource, and neither do a few old browsers.
        // The page is already fully rendered without it, so there is nothing
        // to fall back to — it just stops updating by itself, and the
        // indicator stays hidden rather than claiming to be live.
        if (typeof window === 'undefined' || !('EventSource' in window)) return;

        target = url();
        if (!target) return;

        document.addEventListener('visibilitychange', onVisibilityChange);
        stopListening = router.on('success', onVisitSuccess);

        // A tab restored from the background starts hidden, so this is not
        // always true at mount.
        if (document.visibilityState !== 'hidden') connect();
    });

    onBeforeUnmount(() => {
        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', onVisibilityChange);
        }

        stopListening?.();

        disconnect();
    });

    return { streaming, stale };
}
