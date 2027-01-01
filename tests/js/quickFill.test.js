import { describe, expect, it } from 'vitest';
import { blankDraft, canLandOn, isEmptyDraft, nextEmptyPosition, placeBeside, shapes } from '@/Support/quickFill';

const cow = { id: 'cow', title: 'Cow', icon_url: '/cow.png', wiki_kind: 'monster' };

describe('board tiles', () => {
    it('reads a tile that has no row yet as empty', () => {
        expect(isEmptyDraft(shapes.board.read({ id: null, position: 3, type: 'NORMAL' }))).toBe(true);
    });

    it('drops everything a jump cannot carry', () => {
        const draft = { ...blankDraft(), task: cow, title: 'Moo', count: 5, type: 'LADDER', target: 9 };

        expect(shapes.board.body({ position: 3 }, draft)).toEqual({
            position: 3, task_id: null, title_override: null, required_count: 1, min_quantity: 1, obtain: 'any', type: 'LADDER', target_position: 9,
        });
    });

    it('drops the task and the target of a reroll tile', () => {
        const draft = { ...blankDraft(), task: cow, title: 'Moo', count: 5, type: 'REROLL', target: 9 };

        expect(isEmptyDraft(draft)).toBe(false);
        expect(shapes.board.body({ position: 3 }, draft)).toEqual({
            position: 3, task_id: null, title_override: null, required_count: 1, min_quantity: 1, obtain: 'any', type: 'REROLL', target_position: null,
        });
    });

    it('keeps no target on an ordinary tile, nor a minimum on a monster', () => {
        const body = shapes.board.body({ position: 3 }, { ...blankDraft(), task: cow, count: 5, min: 25, target: 9 });

        expect(body).toMatchObject({ task_id: 'cow', required_count: 5, min_quantity: 1, target_position: null });
    });

    it('asks a minimum of a drop, and none of an item to gather', () => {
        const lobster = { id: 'lobster', title: 'Raw lobster', wiki_kind: 'item' };
        const draft = { ...blankDraft(), task: lobster, count: 50, min: 5 };

        expect(shapes.board.body({ position: 3 }, draft)).toMatchObject({ min_quantity: 5, obtain: 'any' });
        expect(shapes.board.body({ position: 3 }, { ...draft, obtain: 'gather' })).toMatchObject({ required_count: 50, min_quantity: 1, obtain: 'gather' });
        expect(shapes.battleship.body({}, { ...draft, obtain: 'gather' })).toMatchObject({ obtain: 'gather' });
        expect(shapes.bingo.body({}, { ...draft, task: cow, obtain: 'gather' })).toMatchObject({ obtain: 'any' });
    });

    it('counts a cleared number field as one', () => {
        expect(shapes.board.body({ position: 3 }, { ...blankDraft(), title: 'x', count: null, min: null }))
            .toMatchObject({ required_count: 1, min_quantity: 1 });
    });
});

describe('bingo squares', () => {
    it('gives the page the label and icon it draws', () => {
        expect(shapes.bingo.write({ id: 's', position: 0 }, { ...blankDraft(), task: cow }))
            .toMatchObject({ id: 's', label: 'Cow', iconUrl: '/cow.png', titleOverride: null, points: 1 });
    });

    it('takes the task off a free square and keeps its points', () => {
        expect(shapes.bingo.body({ id: 's' }, { ...blankDraft(), task: cow, count: 4, free: true, points: 0 }))
            .toMatchObject({ task_id: null, required_count: 1, is_wildcard: true, points: 0 });
    });
});

describe('nextEmptyPosition', () => {
    it('wraps round, and stops when nothing is left', () => {
        const empty = new Set([1, 4]);

        expect(nextEmptyPosition(4, 5, (p) => empty.has(p))).toBe(1);
        expect(nextEmptyPosition(1, 5, (p) => p === 1)).toBeNull();
    });
});

describe('canLandOn', () => {
    it('sends a snake down and a ladder up', () => {
        expect(canLandOn('SNAKE', 5, 4, 25)).toBe(true);
        expect(canLandOn('SNAKE', 5, 6, 25)).toBe(false);
        expect(canLandOn('LADDER', 5, 24, 25)).toBe(true);
        expect(canLandOn('LADDER', 5, 5, 25)).toBe(false);
    });

    it('starts nothing on the first or the last tile', () => {
        expect(canLandOn('LADDER', 0, 5, 25)).toBe(false);
        expect(canLandOn('SNAKE', 24, 5, 25)).toBe(false);
    });
});

describe('placeBeside', () => {
    const panel = { width: 340, height: 400 };
    const rect = (left, top) => ({ left, top, right: left + 90, bottom: top + 90, width: 90, height: 90 });

    it('sits right of the tile, or left where there is no room', () => {
        expect(placeBeside(rect(100, 100), panel, { width: 1280, height: 800 })).toEqual({ left: 200, top: 100 });
        expect(placeBeside(rect(1100, 100), panel, { width: 1280, height: 800 })).toEqual({ left: 750, top: 100 });
    });

    it('stays inside the viewport', () => {
        expect(placeBeside(rect(100, 700), panel, { width: 1280, height: 800 }).top).toBe(390);
    });
});
