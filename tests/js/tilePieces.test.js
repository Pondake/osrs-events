import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { h, nextTick } from 'vue';

const TilePieces = (await import('@/Components/TilePieces.vue')).default;

// Renders like Nuxt UI's group: the count first, then the faces back to front.
const avatarGroup = {
    props: ['max'],
    setup: (props, { slots }) => () => {
        const all = slots.default().flatMap((node) => node.children);
        const shown = all.slice(0, props.max).reverse();
        const rest = all.length - shown.length;

        return h('div', [
            rest > 0 ? h('b', { 'data-slot': 'base' }, `+${rest}`) : null,
            ...shown.map((node) => h(node, { 'data-slot': 'base' })),
        ].filter(Boolean));
    },
};

function row(count, props = {}) {
    const pieces = Array.from({ length: count }, (_, i) => ({ id: `p${i}`, name: `Player ${i}`, avatarUrl: null, isYou: i === 0, rank: i + 1 }));

    return mount(TilePieces, {
        props: { pieces, ...props },
        global: {
            stubs: {
                'u-avatar-group': avatarGroup,
                'u-avatar': { props: ['alt'], template: '<i class="face">{{ alt }}</i>' },
                'u-popover': { props: ['open'], template: '<div v-if="open" class="card"><slot name="content" /></div>' },
            },
            mocks: { $t: (key, values = {}) => `${key}:${Object.values(values).join()}` },
        },
    });
}

const faces = (wrapper) => wrapper.findAll('.face').map((face) => face.text()).reverse();
const count = (wrapper) => (wrapper.find('b').exists() ? wrapper.find('b').text() : null);

async function send(element, type, pointerType = 'mouse') {
    element.element.dispatchEvent(new PointerEvent(type, { pointerType, bubbles: type === 'pointerover' }));
    await nextTick();
}

async function hover(wrapper, element, pointerType = 'mouse') {
    await send(wrapper, 'pointerenter', pointerType);
    await send(element, 'pointerover', pointerType);
}

describe('TilePieces', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('gives up to three players a face', () => {
        const wrapper = row(3);

        expect(faces(wrapper)).toEqual(['Player 0', 'Player 1', 'Player 2']);
        expect(count(wrapper)).toBeNull();
    });

    it('shows two faces and a count for a crowd, and one on a phone', () => {
        expect(faces(row(20))).toEqual(['Player 0', 'Player 1']);
        expect(count(row(20))).toBe('+18');
        expect(faces(row(20, { compact: true }))).toEqual(['Player 0']);
        expect(count(row(20, { compact: true }))).toBe('+19');
    });

    it('opens the card of the player under the pointer only once the faces have spread', async () => {
        const wrapper = row(20);

        await hover(wrapper, wrapper.findAll('.face')[1]);
        await vi.advanceTimersByTimeAsync(100);
        expect(wrapper.find('.card').exists()).toBe(false);

        await vi.advanceTimersByTimeAsync(100);
        expect(wrapper.find('.card').text()).toContain('Player 0');
        expect(wrapper.find('.card').text()).toContain('board.piece_rank:1');

        await send(wrapper.findAll('.face')[0], 'pointerover');
        expect(wrapper.find('.card').text()).toContain('Player 1');

        await send(wrapper, 'pointerleave');
        expect(wrapper.find('.card').exists()).toBe(false);
    });

    it('lists everybody behind the count', async () => {
        const wrapper = row(30);

        await hover(wrapper, wrapper.find('b'));
        await vi.advanceTimersByTimeAsync(200);

        expect(wrapper.findAll('.card li')).toHaveLength(20);
        expect(wrapper.find('.card').text()).toContain('Player 2');
        expect(wrapper.find('.card').text()).toContain('board.detail_more:8');
    });

    it('opens no card for a finger, or when names are withheld', async () => {
        const touched = row(3);
        await hover(touched, touched.find('.face'), 'touch');

        const nameless = row(3, { named: false });
        await hover(nameless, nameless.find('.face'));
        await vi.advanceTimersByTimeAsync(300);

        expect(touched.find('.card').exists()).toBe(false);
        expect(nameless.find('.card').exists()).toBe(false);
        expect(faces(nameless)).toEqual(['', '', '']);
    });
});
