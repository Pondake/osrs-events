// A monster is killed, an item drops or is gathered. Wiki tasks carry which one
// they are (`wiki_kind`); anything else (an activity, own wording) keeps both
// questions. The plugin only sees drops, so for an item the host says which.
export function countingFor(task, gathered = false) {
    const kind = task?.wiki_kind ?? null;
    const isGathered = kind === 'item' && Boolean(gathered);

    return {
        countKey: kind === 'monster'
            ? 'tile_editor.required_kills'
            : isGathered ? 'tile_editor.required_items'
                : kind === 'item' ? 'tile_editor.required_drops' : 'tile_editor.required_count',
        asksMinimum: kind !== 'monster' && !isGathered,
        asksGathered: kind === 'item',
        gathered: isGathered,
    };
}
