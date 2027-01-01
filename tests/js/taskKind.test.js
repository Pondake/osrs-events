import { describe, expect, it } from 'vitest';

import { countingFor, obtainNotice } from '@/Support/taskKind';

describe('countingFor', () => {
    it('asks for kills and no minimum on a monster', () => {
        expect(countingFor({ wiki_kind: 'monster' })).toEqual({ countKey: 'tile_editor.required_kills', asksMinimum: false, asksObtain: false, obtain: 'any' });
    });

    it('asks how an item may be obtained', () => {
        expect(countingFor({ wiki_kind: 'item' })).toEqual({ countKey: 'tile_editor.required_count', asksMinimum: true, asksObtain: true, obtain: 'any' });
        expect(countingFor({ wiki_kind: 'item' }, 'drop')).toMatchObject({ countKey: 'tile_editor.required_drops', asksMinimum: true, obtain: 'drop' });
        expect(countingFor({ wiki_kind: 'item' }, 'gather')).toMatchObject({ countKey: 'tile_editor.required_items', asksMinimum: false, obtain: 'gather' });
        expect(countingFor({ wiki_kind: 'monster' }, 'gather').obtain).toBe('any');
    });

    it('says what counts unless anything does', () => {
        expect(obtainNotice('any', 5)).toBeNull();
        expect(obtainNotice('drop')).toBe('common.drop_notice');
        expect(obtainNotice('gather', 5)).toBe('common.gathered_count_notice');
    });

    it('keeps both questions for anything else', () => {
        expect(countingFor({ wiki_kind: null })).toEqual({ countKey: 'tile_editor.required_count', asksMinimum: true, asksObtain: false, obtain: 'any' });
        expect(countingFor(null)).toEqual({ countKey: 'tile_editor.required_count', asksMinimum: true, asksObtain: false, obtain: 'any' });
    });
});
