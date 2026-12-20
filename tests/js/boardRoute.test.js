import { describe, expect, it } from 'vitest';

import { moveFromStream, pathData, routeGeometry } from '@/Support/boardRoute';
import { tileCenter } from '@/Support/snakesLadders';

describe('routeGeometry', () => {
    it('walks every tile in between, following the rows', () => {
        const { legs, stops } = routeGeometry([{ seq: 1, from: 5, landed: 9, to: 9, jump: null }], 7);

        expect(legs).toHaveLength(1);
        expect(legs[0].points).toHaveLength(5);
        // Tile 7 is the first tile of the second row, straight above tile 6.
        expect(legs[0].points[2]).toEqual(tileCenter(7, 7));
        expect(stops).toMatchObject([{ seq: 1, position: 9, at: tileCenter(9, 7) }]);
    });

    it('adds the ride after landing on a snake or ladder', () => {
        const { legs } = routeGeometry([{ seq: 1, from: 0, landed: 3, to: 15, jump: 'ladder' }], 7);

        expect(legs.map((leg) => leg.kind)).toEqual(['walk', 'ladder']);
        expect(legs[1].points.at(-1)).toEqual(tileCenter(15, 7));
    });

    it('shifts the lap after a snake so a stretch walked twice shows twice', () => {
        const { legs } = routeGeometry([
            { seq: 1, from: 10, landed: 12, to: 2, jump: 'snake' },
            { seq: 2, from: 2, landed: 6, to: 6, jump: null },
        ], 7);

        const second = legs.find((leg) => leg.key === '2-walk');
        expect(second.points[0]).not.toEqual(tileCenter(2, 7));
    });

    it('draws nothing to walk for a roll that stays put at the finish', () => {
        const { legs, stops } = routeGeometry([{ seq: 1, from: 48, landed: 48, to: 48, jump: null }], 7);

        expect(legs).toHaveLength(0);
        expect(stops).toHaveLength(1);
    });
});

describe('pathData', () => {
    it('writes an SVG path through the points', () => {
        expect(pathData([{ x: 1, y: 2 }, { x: 3.456, y: 4 }])).toBe('M1.00 2.00 L3.46 4.00');
    });
});

describe('moveFromStream', () => {
    it('reads a move off a live player row', () => {
        const move = moveFromStream({ move_seq: 4, last_move_from: 3, last_move_landed: 8, current_position: 20, last_move_jump: 'ladder' });

        expect(move).toMatchObject({ seq: 4, rolled: 5, from: 3, landed: 8, to: 20, jump: 'ladder', by: null });
    });
});

describe('stop timing', () => {
    it('reaches each stop in order and the last one at the end', () => {
        const { stops } = routeGeometry([
            { seq: 1, from: 0, landed: 3, to: 3, jump: null },
            { seq: 2, from: 3, landed: 5, to: 15, jump: 'ladder' },
        ], 7);

        expect(stops[0].reachedAt).toBeGreaterThan(0);
        expect(stops[0].reachedAt).toBeLessThan(stops[1].reachedAt);
        expect(stops[1].reachedAt).toBeCloseTo(1);
    });
});

describe('laps and shared stops', () => {
    it('marks everything before the last snake as an earlier lap', () => {
        const { legs, lastLap } = routeGeometry([
            { seq: 1, from: 10, landed: 12, to: 2, jump: 'snake' },
            { seq: 2, from: 2, landed: 6, to: 6, jump: null },
        ], 7);

        expect(lastLap).toBe(1);
        expect(legs.find((leg) => leg.key === '1-walk').lap).toBe(0);
        expect(legs.find((leg) => leg.key === '2-walk').lap).toBe(1);
    });

    it('gives two rolls that end on the same tile in the same lap one stop', () => {
        const { stops } = routeGeometry([
            { seq: 1, from: 0, landed: 4, to: 4, jump: null },
            { seq: 2, from: 4, landed: 9, to: 1, jump: 'snake' },
            { seq: 3, from: 1, landed: 4, to: 4, jump: null },
            { seq: 4, from: 4, landed: 4, to: 4, jump: null },
        ], 7);

        expect(stops.map((stop) => stop.seqs)).toEqual([[1], [2], [3, 4]]);
    });
});
