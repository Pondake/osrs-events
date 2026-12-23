import { beforeEach, describe, expect, it, vi } from 'vitest';

const listeners = {};

vi.mock('@inertiajs/vue3', () => ({
    router: { on: (name, callback) => { listeners[name] = callback; } },
}));

import { installUmami } from '@/Support/umami';

const visitAs = (user) => listeners.navigate({ detail: { page: { props: { auth: { user } } } } });
const send = (payload) => window.umamiBeforeSend('event', payload);

describe('what Umami may send', () => {
    beforeEach(() => installUmami());

    it('sends the address and leaves the title out', () => {
        const sent = send({ url: '/events/1', referrer: 'https://example.com/', title: 'Private event' });

        expect(sent).toEqual({ url: '/events/1', referrer: 'https://example.com/', title: undefined });
    });

    it('removes tokens from the address and the referrer', () => {
        const sent = send({
            url: 'https://site.example/reset-password/secret',
            referrer: '/events/1/join/secret',
        });

        expect(sent.url).toBe('https://site.example/reset-password/token');
        expect(sent.referrer).toBe('/events/1/join/token');
    });

    it('stops for an admin who signs in without a page load', () => {
        visitAs({ isAdmin: true });
        expect(send({ url: '/events' })).toBeNull();

        visitAs({ isAdmin: false });
        expect(send({ url: '/events' })).not.toBeNull();

        visitAs(null);
        expect(send({ url: '/events' })).not.toBeNull();
    });
});
