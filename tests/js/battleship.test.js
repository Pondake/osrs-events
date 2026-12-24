import { describe, expect, it, vi } from 'vitest';
import { useFleet } from '@/Composables/useFleet';
import {
    boxOf, cellsOf, clampToSea, coordinate, isPlaced, placementProblem, proofProblem, randomFleet, shotLog, squaresNearHits, turnedPosition,
} from '@/Support/battleship';

vi.mock('laravel-vue-i18n', () => ({ trans: (key) => key }));

const SIZE = 8;
const fleet = () => [
    { name: 'SLOOP', length: 4, position: null, vertical: false },
    { name: 'SKIFF', length: 3, position: null, vertical: false },
    { name: 'LONGBOAT', length: 3, position: null, vertical: false },
    { name: 'RAFT', length: 2, position: null, vertical: false },
];

describe('the sea', () => {
    it('names squares by column and row', () => {
        expect([0, 7, 8, 63].map((p) => coordinate(p, SIZE))).toEqual(['A1', 'H1', 'A2', 'H8']);
    });

    it('covers the squares a ship lies on', () => {
        expect(cellsOf({ length: 3, position: 10, vertical: false }, SIZE)).toEqual([10, 11, 12]);
        expect(cellsOf({ length: 3, position: 10, vertical: true }, SIZE)).toEqual([10, 18, 26]);
        expect(cellsOf({ length: 3, position: null }, SIZE)).toEqual([]);
        expect(boxOf({ length: 2, position: 9, vertical: true }, SIZE)).toEqual({ left: '12.5%', top: '12.5%', width: '12.5%', height: '25%' });
    });
});

describe('placing', () => {
    const [sloop, skiff] = fleet();
    const placed = [{ ...sloop, position: 0 }, skiff];

    it('refuses a ship off the sea or on another ship, and allows touching', () => {
        expect(placementProblem(placed, skiff, 6, 0, SIZE)).toEqual({ key: 'off' });
        expect(placementProblem(placed, skiff, 3, 0, SIZE)).toEqual({ key: 'overlap', other: 'SLOOP' });
        expect(placementProblem(placed, skiff, 4, 0, SIZE)).toBeNull();
    });

    it('pulls a drop near the edge back onto the sea', () => {
        expect(clampToSea(skiff, 7, 9, SIZE)).toEqual([5, 7]);
    });

    it('turns a ship at the edge by moving it up', () => {
        expect(turnedPosition([{ ...sloop, position: 56 }], { ...sloop, position: 56 }, SIZE)).toBe(32);
    });

    it('fills the sea at random without overlap', () => {
        for (let i = 0; i < 50; i++) {
            const cells = randomFleet(fleet(), SIZE).flatMap((ship) => cellsOf(ship, SIZE));
            expect(new Set(cells).size).toBe(12);
            expect(Math.max(...cells)).toBeLessThan(64);
        }
    });

    it('does not favour the middle of the sea with a random fleet', () => {
        const count = Array(64).fill(0);
        for (let i = 0; i < 4000; i++) {
            for (const ship of randomFleet(fleet(), SIZE)) cellsOf(ship, SIZE).forEach((cell) => count[cell]++);
        }

        const corner = count[0] + count[7] + count[56] + count[63];
        const middle = count[27] + count[28] + count[35] + count[36];
        expect(corner / middle).toBeGreaterThan(0.55);
    });
});

describe('useFleet', () => {
    it('says why a move is refused and leaves the fleet alone', () => {
        const onChange = vi.fn();
        const it = useFleet({ size: () => SIZE, onChange });
        it.load(fleet());

        expect(it.place('SLOOP', 0, 0)).toBe(true);
        expect(it.place('SKIFF', 2, 0)).toBe(false);
        expect(it.problem.value).toBe('battleship.no_room_overlap');
        expect(it.missing.value.map((ship) => ship.name)).toEqual(['SKIFF', 'LONGBOAT', 'RAFT']);
        expect(onChange).toHaveBeenCalledTimes(1);
    });

    it('undoes one step at a time', () => {
        const it = useFleet({ size: () => SIZE });
        it.load(fleet());
        it.place('SLOOP', 0, 0);
        it.turn('SLOOP');
        expect(it.ships.value[0]).toMatchObject({ position: 0, vertical: true });

        it.undo();
        expect(it.ships.value[0]).toMatchObject({ position: 0, vertical: false });
        it.undo();
        it.undo();
        expect(it.ships.value.some(isPlaced)).toBe(false);
    });
});

describe('during the battle', () => {
    it('marks open squares beside a hit, not beside a wreck', () => {
        expect([...squaresNearHits([0, 20], new Set([20]), new Set([0, 1, 20]), SIZE)]).toEqual([8]);
    });

    it('puts the newest shot first and names the ship that shot sank', () => {
        const shot = (position, result, at) => ({ position, result, at, teamId: 'red' });
        const log = shotLog({
            size: SIZE,
            teams: [{ id: 'red', ships: [] }, { id: 'blue', ships: [{ name: 'RAFT', length: 2, position: 0, vertical: false, sunk: true }] }],
            shots: [shot(0, 'HIT', '2026-01-01T10:00:00Z'), shot(5, 'MISS', '2026-01-01T11:00:00Z'), shot(1, 'HIT', '2026-01-01T12:00:00Z')],
        });

        expect(log.map((line) => [line.position, line.sank])).toEqual([[1, 'RAFT'], [5, null], [0, null]]);
    });

    it('wants a real link as proof', () => {
        expect(proofProblem(' ')).toBe('battleship.claim_proof_required');
        expect(proofProblem('javascript:alert(1)')).toBe('battleship.claim_proof_invalid');
        expect(proofProblem('https://i.imgur.com/a.png')).toBeNull();
    });
});
