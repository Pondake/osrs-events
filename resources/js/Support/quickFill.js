/**
 * One shape for a Snakes & Ladders tile and a bingo square, so quick fill can
 * edit both. The page's own records stay as the server sends them: `read`
 * turns one into a draft, `write` lays a draft back over it, `body` is what is
 * posted.
 */
import { canHoldJump } from '@/Support/board';
import { countingFor } from '@/Support/taskKind';

/**
 * How long a tile's details get to leave before the editor takes their place.
 * Also past the moment Safari puts the page back where it was, which would
 * undo the editor's own scroll to the tile.
 */
export const DETAIL_CLOSES_IN = 300;

const atLeastOne = (value) => Math.max(1, Math.round(Number(value)) || 1);

export const isJump = (draft) => draft.type === 'SNAKE' || draft.type === 'LADDER';

const hasTask = (draft) => draft.type === 'NORMAL' && !draft.free;

/** What is stored for the counts: a jump, a reroll or a free square asks for nothing. */
function counts(draft) {
    const asksNothing = !hasTask(draft);
    const counting = countingFor(draft.task, draft.gathered);

    return {
        count: asksNothing ? 1 : Math.min(atLeastOne(draft.count), 1000),
        min: asksNothing || !counting.asksMinimum ? 1 : atLeastOne(draft.min),
        gathered: !asksNothing && counting.gathered,
    };
}

const board = {
    read: (tile) => ({
        task: tile?.task ?? null,
        title: tile?.title_override ?? '',
        count: tile?.required_count ?? 1,
        min: tile?.min_quantity ?? 1,
        gathered: tile?.gathered ?? false,
        type: tile?.type ?? 'NORMAL',
        target: tile?.target_position ?? null,
        points: 1,
        free: false,
    }),
    write(tile, draft) {
        const { count, min, gathered } = counts(draft);
        const asks = hasTask(draft);

        return {
            ...tile,
            task: asks ? draft.task : null,
            task_id: asks ? (draft.task?.id ?? null) : null,
            title_override: asks ? (draft.title || null) : null,
            required_count: count,
            min_quantity: min,
            gathered,
            type: draft.type,
            target_position: isJump(draft) ? draft.target : null,
        };
    },
    body(tile, draft) {
        const { task_id, title_override, required_count, min_quantity, gathered, type, target_position } = board.write(tile, draft);

        return { position: tile.position, task_id, title_override, required_count, min_quantity, gathered, type, target_position };
    },
};

const bingo = {
    read: (square) => ({
        task: square?.task ?? null,
        title: square?.titleOverride ?? '',
        count: square?.requiredCount ?? 1,
        min: square?.minQuantity ?? 1,
        gathered: square?.gathered ?? false,
        type: 'NORMAL',
        target: null,
        points: square?.points ?? 1,
        free: square?.isWildcard ?? false,
    }),
    write(square, draft) {
        const { count, min, gathered } = counts(draft);
        const task = draft.free ? null : draft.task;
        const points = Number(draft.points ?? 1);

        return {
            ...square,
            task,
            titleOverride: draft.title || null,
            label: draft.title || task?.title || null,
            iconUrl: task?.icon_url ?? null,
            requiredCount: count,
            minQuantity: min,
            gathered,
            points: Number.isFinite(points) ? Math.min(Math.max(Math.round(points), 0), 1000) : 1,
            isWildcard: draft.free,
        };
    },
    body(square, draft) {
        const { task, titleOverride, requiredCount, minQuantity, gathered, points, isWildcard } = bingo.write(square, draft);

        return {
            task_id: task?.id ?? null,
            title_override: titleOverride,
            required_count: requiredCount,
            min_quantity: minQuantity,
            gathered,
            points,
            is_wildcard: isWildcard,
        };
    },
};

const battleship = {
    ...bingo,
    body(square, draft) {
        const { task_id, title_override, required_count, min_quantity, gathered } = bingo.body(square, draft);

        return { task_id, title_override, required_count, min_quantity, gathered };
    },
};

export const shapes = { board, bingo, battleship };

export function blankDraft(draft = {}) {
    return { ...board.read(null), points: draft.points ?? 1 };
}

export function isEmptyDraft(draft) {
    return draft.type === 'NORMAL' && !draft.task && !draft.title && !draft.free;
}

/** The empty position after `from`, wrapping round to the start. Null when none is left. */
export function nextEmptyPosition(from, total, isEmptyAt) {
    for (let step = 1; step < total; step++) {
        const position = (from + step) % total;

        if (isEmptyAt(position)) return position;
    }

    return null;
}

export function canLandOn(type, from, position, total) {
    return canHoldJump(from, total) && (type === 'SNAKE' ? position < from : position > from) && position >= 0 && position < total;
}

/**
 * Where the panel goes beside a tile: right of it, else left, else under or
 * above, and always inside the viewport.
 */
export function placeBeside(tile, panel, viewport, gap = 10) {
    const clamp = (value, max) => Math.max(gap, Math.min(value, max - gap));
    const top = clamp(tile.top, viewport.height - panel.height);

    if (tile.right + gap + panel.width + gap <= viewport.width) return { left: tile.right + gap, top };
    if (tile.left - gap - panel.width >= gap) return { left: tile.left - gap - panel.width, top };

    const left = clamp(tile.left + tile.width / 2 - panel.width / 2, viewport.width - panel.width);
    const below = tile.bottom + gap;

    return below + panel.height + gap <= viewport.height
        ? { left, top: below }
        : { left, top: clamp(tile.top - gap - panel.height, viewport.height - panel.height) };
}
