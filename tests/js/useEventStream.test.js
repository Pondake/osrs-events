import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { mount } from '@vue/test-utils';

import { router } from '@inertiajs/vue3';

import { useEventStream } from '@/Composables/useEventStream';

/**
 * The composable asks Inertia for fresh props when the event itself was
 * edited, so the router is the observable end of that.
 */
const pageProps = { canEdit: false };
const toastAdd = vi.fn();

vi.mock('@nuxt/ui/composables/useToast', () => ({ useToast: () => ({ add: toastAdd }) }));

vi.mock('@inertiajs/vue3', () => {
    const listeners = {};

    return {
        usePage: () => ({ props: pageProps }),
        router: {
            reload: vi.fn(),
            on: vi.fn((name, handler) => {
                (listeners[name] ??= new Set()).add(handler);

                return () => listeners[name].delete(handler);
            }),
            fire: (name) => listeners[name]?.forEach((handler) => handler()),
        },
    };
});

/**
 * The live channel's connection handling.
 *
 * Worth testing away from a page, because what it manages is invisible when
 * it works and expensive when it does not. Every open connection holds a PHP
 * worker for its whole life, and a browser will only hold so many to one
 * origin — measured against the dev server, a SECOND stream to the same
 * origin does not connect at all while the first is open, and ordinary
 * requests from that tab queue behind it. So "did we actually let go of the
 * connection" is a real question with a real cost attached, and nothing on
 * the page shows the answer either way.
 */

/** Stands in for the browser's EventSource, recording what was done to it. */
class FakeEventSource {
    static instances = [];

    static get live() {
        return FakeEventSource.instances.filter((source) => !source.closed);
    }

    constructor(url) {
        this.url = url;
        this.closed = false;
        this.readyState = 0;
        this.listeners = {};
        FakeEventSource.instances.push(this);
    }

    addEventListener(name, handler) {
        (this.listeners[name] ??= []).push(handler);
    }

    emit(name, payload) {
        (this.listeners[name] ?? []).forEach((handler) => handler(payload));
    }

    close() {
        this.closed = true;
        this.readyState = 2;
    }
}

/** happy-dom's visibilityState is read-only, so it gets replaced outright. */
function setVisibility(state) {
    Object.defineProperty(document, 'visibilityState', { value: state, configurable: true });
    document.dispatchEvent(new Event('visibilitychange'));
}

/**
 * Every mount is tracked and torn down afterwards.
 *
 * The visibility listener lives on the shared `document`, so a component left
 * mounted by one test still answers the visibilitychange the NEXT test fires
 * — and opens a connection while that test is counting them. Left alone this
 * shows up as a wrong number in an unrelated assertion.
 */
const mounted = [];

function mountStream({ url = () => '/events/abc/stream' } = {}) {
    const seen = [];

    const wrapper = mount(defineComponent({
        setup() {
            const stream = useEventStream({
                url,
                event: 'bingo',
                onMessage: (payload) => seen.push(payload),
            });

            // The two refs the page renders, in one readable string.
            return () => h('div', `${stream.streaming.value}/${stream.stale.value}`);
        },
    }));

    mounted.push(wrapper);

    return { wrapper, seen };
}

beforeEach(() => {
    router.reload.mockClear();
    toastAdd.mockClear();
    pageProps.canEdit = false;
    FakeEventSource.instances = [];
    vi.stubGlobal('EventSource', FakeEventSource);
    setVisibility('visible');
    vi.useFakeTimers();
});

afterEach(() => {
    mounted.splice(0).forEach((wrapper) => wrapper.unmount());
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('connecting', () => {
    it('opens one connection to the url it was given', () => {
        mountStream();

        expect(FakeEventSource.live).toHaveLength(1);
        expect(FakeEventSource.live[0].url).toBe('/events/abc/stream');
    });

    /** A finished event has nothing to stream, so it should cost nothing. */
    it('opens nothing when there is no url', () => {
        mountStream({ url: () => null });

        expect(FakeEventSource.instances).toHaveLength(0);
    });

    it('hands parsed payloads to the caller', () => {
        const { seen } = mountStream();

        FakeEventSource.live[0].emit('bingo', { data: JSON.stringify({ squares: 3 }) });

        expect(seen).toEqual([{ squares: 3 }]);
    });

    /** A truncated message must not take the page down with it. */
    it('survives a payload that is not json', () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const { seen } = mountStream();

        FakeEventSource.live[0].emit('bingo', { data: '{oh no' });

        expect(seen).toEqual([]);
        expect(spy).toHaveBeenCalled();
        spy.mockRestore();
    });
});

describe('letting go', () => {
    it('closes the connection when the component goes away', () => {
        const { wrapper } = mountStream();
        const source = FakeEventSource.instances[0];

        wrapper.unmount();

        expect(source.closed).toBe(true);
    });

    /**
     * The reason this composable has a visibility branch at all: a tab nobody
     * is looking at was holding a worker on the server and a connection slot
     * in the browser, and the second cost fell on the tab the user WAS
     * looking at.
     */
    it('drops the connection while the tab is in the background', async () => {
        mountStream();

        setVisibility('hidden');
        await nextTick();

        expect(FakeEventSource.live).toHaveLength(0);
    });

    /**
     * And the page stops claiming to be live while it is not.
     *
     * The indicator reads "Updating live" off this ref. A backgrounded tab
     * kept showing it for as long as the visibility handling existed — which
     * is the one state where it is definitely wrong, and the state a tab
     * spends most of its life in. Caught by watching a real page in a pane
     * that reported itself hidden.
     */
    it('stops saying it is live while the connection is let go', async () => {
        const { wrapper } = mountStream();
        await nextTick();
        expect(wrapper.text()).toBe('true/false');

        setVisibility('hidden');
        await nextTick();

        expect(wrapper.text()).toBe('false/false');

        setVisibility('visible');
        await nextTick();

        expect(wrapper.text()).toBe('true/false');
    });

    it('picks it up again on return', async () => {
        mountStream();

        setVisibility('hidden');
        await nextTick();
        setVisibility('visible');
        await nextTick();

        expect(FakeEventSource.live).toHaveLength(1);
        expect(FakeEventSource.instances).toHaveLength(2);
    });

    /** Two visible events in a row must not leave a second connection open. */
    it('does not stack connections when already connected', async () => {
        mountStream();

        setVisibility('visible');
        setVisibility('visible');
        await nextTick();

        expect(FakeEventSource.live).toHaveLength(1);
    });

    /**
     * The listener outlives the component otherwise, and reconnects a stream
     * for a page that is no longer on screen.
     */
    it('stops listening for visibility once unmounted', async () => {
        const { wrapper } = mountStream();

        wrapper.unmount();
        setVisibility('hidden');
        setVisibility('visible');
        await nextTick();

        expect(FakeEventSource.live).toHaveLength(0);
    });
});

describe('the staleness indicator', () => {
    /**
     * The server ends every stream on a timer, so a disconnect is the normal
     * case. Reporting it immediately would show trouble on a healthy page
     * roughly every 45 seconds, which is how a real failure gets ignored.
     */
    it('does not report trouble the moment a stream ends', async () => {
        const { wrapper } = mountStream();

        FakeEventSource.live[0].emit('error', new Event('error'));
        await nextTick();

        expect(wrapper.text()).toBe('true/false');
    });

    it('reports trouble once the reconnect fails to land', async () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const { wrapper } = mountStream();

        FakeEventSource.live[0].emit('error', new Event('error'));
        vi.advanceTimersByTime(7000);
        await nextTick();

        expect(wrapper.text()).toBe('true/true');
        spy.mockRestore();
    });

    it('clears once a message arrives again', async () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const { wrapper } = mountStream();

        FakeEventSource.live[0].emit('error', new Event('error'));
        vi.advanceTimersByTime(7000);
        await nextTick();
        expect(wrapper.text()).toBe('true/true');

        FakeEventSource.live[0].emit('bingo', { data: '{}' });
        await nextTick();

        expect(wrapper.text()).toBe('true/false');
        spy.mockRestore();
    });

    /**
     * A host pausing or resuming on a single-worker server stalls the stream
     * behind their own request. The response is fresh data, so the page must
     * not keep calling itself out of date.
     */
    it('clears when a visit brings fresh props', async () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const { wrapper } = mountStream();

        FakeEventSource.live[0].emit('error', new Event('error'));
        vi.advanceTimersByTime(7000);
        await nextTick();
        expect(wrapper.text()).toBe('true/true');

        router.fire('success');
        await nextTick();

        expect(wrapper.text()).toBe('true/false');
        spy.mockRestore();
    });

    it('goes stale again if the stream still does not come back', async () => {
        const spy = vi.spyOn(console, 'error').mockImplementation(() => {});
        const { wrapper } = mountStream();

        FakeEventSource.live[0].emit('error', new Event('error'));
        vi.advanceTimersByTime(7000);
        router.fire('success');
        vi.advanceTimersByTime(7000);
        await nextTick();

        expect(wrapper.text()).toBe('true/true');
        spy.mockRestore();
    });

    /**
     * A deliberate disconnect is not a fault. Without this the indicator
     * would light up on a tab that was backgrounded on purpose — and be
     * sitting there lit when the user came back.
     */
    it('does not go stale because the tab was backgrounded', async () => {
        const { wrapper } = mountStream();

        setVisibility('hidden');
        vi.advanceTimersByTime(30000);
        await nextTick();

        // Not live, because the connection was let go on purpose — and not
        // STALE either, which is the half this test is about. A deliberate
        // disconnect is not a fault to report.
        expect(wrapper.text()).toBe('false/false');
    });
});

describe('event edits', () => {
    const message = (version) => ({ data: JSON.stringify({ squares: 1, event_version: version }) });

    /**
     * The first message is a statement of what the server has now, not a
     * change to it. Reloading on it would mean every connection — including
     * the reconnect that happens every 45 seconds by design — costing an
     * extra round trip for nothing.
     */
    it('does not reload on the first message it sees', () => {
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));

        expect(router.reload).not.toHaveBeenCalled();
    });

    it('reloads when the version changes', () => {
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('def'));

        expect(router.reload).toHaveBeenCalledTimes(1);
    });

    /** Somebody is reading the page. Moving them to the top would be worse
     *  than the change they are being told about. */
    it('keeps the scroll and the page state', () => {
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('def'));

        expect(router.reload).toHaveBeenCalledWith(expect.objectContaining({ preserveScroll: true, preserveState: true }));
    });

    /** The channel pushes every few seconds; only an edit is an edit. */
    it('leaves the page alone while the version holds', () => {
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('abc'));

        expect(router.reload).not.toHaveBeenCalled();
    });

    /** Becoming a host arrives as an event edit; the reload says whether this viewer's own rights moved. */
    it('says so when the reload makes this viewer a host', async () => {
        pageProps.canEdit = false;
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('def'));
        router.reload.mock.calls[0][0].onSuccess({ props: { canEdit: true } });
        await vi.dynamicImportSettled();

        expect(toastAdd).toHaveBeenCalledWith(expect.objectContaining({ id: 'event-role-changed', color: 'success' }));
    });

    it('stays quiet when an edit leaves this viewer where they were', async () => {
        pageProps.canEdit = true;
        mountStream();

        FakeEventSource.live[0].emit('bingo', message('abc'));
        FakeEventSource.live[0].emit('bingo', message('def'));
        router.reload.mock.calls[0][0].onSuccess({ props: { canEdit: true } });
        await vi.dynamicImportSettled();

        expect(toastAdd).not.toHaveBeenCalled();
    });

    /** An older bundle may still be streaming payloads without one. */
    it('ignores a payload that carries no version', () => {
        mountStream();

        FakeEventSource.live[0].emit('bingo', { data: JSON.stringify({ squares: 1 }) });
        FakeEventSource.live[0].emit('bingo', { data: JSON.stringify({ squares: 2 }) });

        expect(router.reload).not.toHaveBeenCalled();
    });
});
