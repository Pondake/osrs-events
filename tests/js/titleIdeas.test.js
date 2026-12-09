import { describe, expect, it } from 'vitest';
import { randomTitle, titleIdeaKeys } from '@/Support/titleIdeas';
import en from '../../lang/en.json';

describe('title ideas', () => {
    it('has a translation for every key in every pool', () => {
        for (const type of ['SNAKES_LADDERS', 'BINGO', 'SKILL_RACE', 'DROP_RACE']) {
            for (const key of titleIdeaKeys(type)) expect(en[key], key).toBeTruthy();
        }
    });

    it('mixes the generic pool with the type pool', () => {
        const keys = titleIdeaKeys('BINGO');

        expect(keys).toContain('events.title_idea_generic_1');
        expect(keys).toContain('events.title_idea_bingo_1');
        expect(keys.some((k) => k.includes('drop_race'))).toBe(false);
    });

    it('never hands back the title already in the field', () => {
        const first = randomTitle('BINGO', '', () => 0);

        expect(randomTitle('BINGO', first, () => 0)).not.toBe(first);
    });
});
