import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';

const TilePieces = (await import('@/Components/TilePieces.vue')).default;

function row(count, props = {}) {
    const pieces = Array.from({ length: count }, (_, i) => ({ id: `p${i}`, name: `Player ${i}`, avatarUrl: null }));
    const wrapper = mount(TilePieces, {
        props: { pieces, ...props },
        global: { stubs: { 'u-avatar': { props: ['alt'], template: '<i class="face">{{ alt }}</i>' } } },
    });

    return {
        faces: wrapper.findAll('.face').map((face) => face.text()),
        more: wrapper.find('[data-more-pieces]').exists() ? wrapper.find('[data-more-pieces]').text() : null,
    };
}

describe('TilePieces', () => {
    it('gives up to three players a face', () => {
        expect(row(3)).toEqual({ faces: ['Player 0', 'Player 1', 'Player 2'], more: null });
    });

    it('shows two faces and a count for a crowd', () => {
        expect(row(4)).toEqual({ faces: ['Player 0', 'Player 1'], more: '+2' });
        expect(row(20)).toEqual({ faces: ['Player 0', 'Player 1'], more: '+18' });
    });

    it('shows one face and a count on a phone', () => {
        expect(row(20, { compact: true })).toEqual({ faces: ['Player 0'], more: '+19' });
    });

    it('leaves the names out when they are withheld', () => {
        expect(row(2, { named: false }).faces).toEqual(['', '']);
    });
});
