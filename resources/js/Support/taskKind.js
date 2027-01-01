// A monster is killed, an item drops or is gathered. Wiki tasks carry which one
// they are (`wiki_kind`); anything else (an activity, own wording) keeps both
// questions. For an item the host says how it may be obtained, because the
// plugin only sees drops and rewards.
export function countingFor(task, obtain = 'any') {
    const kind = task?.wiki_kind ?? null;
    const way = kind === 'item' ? obtain ?? 'any' : 'any';

    return {
        countKey: {
            monster: 'tile_editor.required_kills',
            drop: 'tile_editor.required_drops',
            gather: 'tile_editor.required_items',
        }[kind === 'monster' ? kind : way] ?? 'tile_editor.required_count',
        asksMinimum: kind !== 'monster' && way !== 'gather',
        asksObtain: kind === 'item',
        obtain: way,
    };
}

/** The line that tells players and hosts what counts, or null when anything does. */
export function obtainNotice(obtain, count = 1) {
    if (obtain === 'drop') return 'common.drop_notice';
    if (obtain === 'gather') return count > 1 ? 'common.gathered_count_notice' : 'common.gathered_notice';

    return null;
}
