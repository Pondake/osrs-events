// A monster is killed, an item drops. Wiki tasks carry which one they are
// (`wiki_kind`); anything else (an activity, own wording) keeps both questions.
export function countingFor(task) {
    const kind = task?.wiki_kind ?? null;

    return {
        countKey: kind === 'monster'
            ? 'tile_editor.required_kills'
            : kind === 'item' ? 'tile_editor.required_drops' : 'tile_editor.required_count',
        asksMinimum: kind !== 'monster',
    };
}
