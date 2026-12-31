import { describe, expect, it } from 'vitest';

import { countingFor } from '@/Support/taskKind';

describe('countingFor', () => {
    it('asks for kills and no minimum on a monster', () => {
        expect(countingFor({ wiki_kind: 'monster' })).toEqual({ countKey: 'tile_editor.required_kills', asksMinimum: false, asksGathered: false, gathered: false });
    });

    it('asks for drops and a minimum on an item', () => {
        expect(countingFor({ wiki_kind: 'item' })).toEqual({ countKey: 'tile_editor.required_drops', asksMinimum: true, asksGathered: true, gathered: false });
    });

    it('keeps both questions for anything else', () => {
        expect(countingFor({ wiki_kind: null })).toEqual({ countKey: 'tile_editor.required_count', asksMinimum: true, asksGathered: false, gathered: false });
        expect(countingFor(null)).toEqual({ countKey: 'tile_editor.required_count', asksMinimum: true, asksGathered: false, gathered: false });
    });
});
