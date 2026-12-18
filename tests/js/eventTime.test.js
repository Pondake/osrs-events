import { describe, expect, it } from 'vitest';
import { describeDifference, formatEventMoment, formatOffset, formatShort, toMoment } from '@/Support/eventTime';

describe('toMoment', () => {
    it('reads the stored moment as it is', () => {
        expect(toMoment('2026-12-19T18:30:00.000000Z').toISOString()).toBe('2026-12-19T18:30:00.000Z');
    });

    it('is null for no date or a broken one', () => {
        expect(toMoment(null)).toBeNull();
        expect(toMoment('not a date')).toBeNull();
    });
});

describe('formatShort', () => {
    const now = new Date('2026-12-18T12:00:00Z');
    const start = new Date('2026-12-19T00:00:00Z');

    it('shows the moment on the clock of the zone it is given', () => {
        expect(formatShort(start, { timeZone: 'UTC', now })).toBe('19 Dec, 00:00');
        expect(formatShort(start, { timeZone: 'Europe/Amsterdam', now })).toMatch(/19 Dec, 0?1:00/);
        expect(formatShort(start, { timeZone: 'America/New_York', now })).toMatch(/18 Dec, (19:00|7:00\s?pm)/i);
    });

    it('adds the year only when it is not this year', () => {
        expect(formatShort(new Date('2027-01-05T00:00:00Z'), { timeZone: 'UTC', now })).toBe('5 Jan 2027, 00:00');
    });
});

describe('formatEventMoment', () => {
    it('says game time outright when asked for UTC', () => {
        expect(formatEventMoment('2026-12-21T20:00:00Z', 'UTC')).toBe('21 Dec 2026, 20:00 UTC');
        expect(formatEventMoment(null)).toBe('—');
    });
});

describe('formatOffset', () => {
    it.each([
        [0, 'UTC'],
        [60, 'UTC+1'],
        [-300, 'UTC−5'],
        [330, 'UTC+5:30'],
    ])('%i minutes reads %s', (minutes, expected) => {
        expect(formatOffset(minutes)).toBe(expected);
    });
});

describe('describeDifference', () => {
    it('says ahead, behind or the same', () => {
        expect(describeDifference(0)).toBe('t:time.same_as_game');
        expect(describeDifference(60)).toBe('t:time.ahead_of_game');
        expect(describeDifference(-330)).toBe('t:time.behind_game');
    });
});
