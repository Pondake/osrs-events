import { describe, expect, it } from 'vitest';
import { openEnd } from '@/Support/board';

describe('openEnd', () => {
    it('names the first and the last tile while they ask for nothing', () => {
        expect(openEnd({ position: 0 }, 25)).toBe('start');
        expect(openEnd({ position: 24, task: null, title_override: '' }, 25)).toBe('finish');
        expect(openEnd({ position: 12 }, 25)).toBeNull();
    });

    it('is an ordinary tile once the host gives it a task', () => {
        expect(openEnd({ position: 0, task_id: 'cow' }, 25)).toBeNull();
        expect(openEnd({ position: 24, title_override: 'Kill a cow' }, 25)).toBeNull();
    });
});
