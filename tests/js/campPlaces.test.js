import { describe, expect, it } from 'vitest';
import { campPlaces } from '@/Support/campPlaces';
import camp from '@/supporters-camp.json';

const people = (count, clans = 0) =>
    Array.from({ length: count }, (_, i) => ({ id: `s${i}`, kind: i < clans ? 'clan' : 'person' }));

describe('campPlaces', () => {
    it('gives everybody a place of their own, in every camp', () => {
        for (const { slots } of Object.values(camp.layouts)) {
            for (let count = 0; count <= slots.length; count++) {
                const places = campPlaces(slots, people(count, Math.floor(count / 3)));

                expect(new Set(places).size).toBe(count);
                expect(places.every((index) => index < count)).toBe(true);
            }
        }
    });

    it('puts clans behind people in a crowd', () => {
        const { slots } = camp.layouts['wide-16'];
        const depth = campPlaces(slots, people(12, 4)).map((index) => slots[index].at[1]);

        expect(Math.max(...depth.slice(0, 4))).toBeLessThanOrEqual(Math.min(...depth.slice(4)));
    });

    it('leaves people where they are when somebody joins or leaves', () => {
        const { slots } = camp.layouts['wide-6'];
        const before = new Map(people(4).map(({ id }, i) => [id, slots[i].at]));

        expect(campPlaces(slots, people(5), before)).toEqual([0, 1, 2, 3, 4]);
        expect(campPlaces(slots, people(4).slice(1), before)).toEqual([1, 2, 0]);
    });
});
