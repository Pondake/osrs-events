import { describe, expect, it } from 'vitest';
import { firelight, shadowMatrix, stepBack } from '@/Support/campLight';

describe('firelight', () => {
    it('is weaker further from the fire', () => {
        expect(firelight([6, 0], [[6, 0]])).toBeLessThan(firelight([2, 0], [[2, 0]]));
    });

    it('is weak behind somebody else, and not beside them', () => {
        const alone = firelight([5, 0], [[5, 0]]);

        expect(firelight([5, 0], [[5, 0], [2.5, 0]])).toBeLessThan(alone / 2);
        expect(firelight([5, 0], [[5, 0], [2.5, 2]])).toBe(alone);
        expect(firelight([5, 0], [[5, 0], [-2.5, 0]])).toBe(alone);
    });
});

describe('shadowMatrix', () => {
    const top = (at) => {
        const [, , c, d] = shadowMatrix(at).match(/-?[\d.]+/g).map(Number);

        return [-c, -d];
    };

    it('points away from the fire', () => {
        expect(top([3, 0])[0]).toBeGreaterThan(0);
        expect(top([-3, 0])[0]).toBeLessThan(0);
        expect(top([0, 3])[1]).toBeGreaterThan(0);
        expect(top([0, -3])[1]).toBeLessThan(0);
    });
});

describe('stepBack', () => {
    it('goes away from the fire, less far on screen towards the viewer', () => {
        expect(stepBack([3, 0], [2, 3], 1)).toBe('50%, 0%');
        expect(stepBack([-3, 0], [2, 3], 1)).toBe('-50%, 0%');
        expect(stepBack([0, 3], [2, 3], 1)).toBe('0%, 13.6%');
    });
});
