import { describe, expect, it } from 'vitest';

import { versionWatch } from '@/Support/versionWatch';

describe('versionWatch', () => {
    it('does not count the first version as a change, zero included', () => {
        const changed = versionWatch();

        expect(changed(0)).toBe(false);
        expect(changed(0)).toBe(false);
        expect(changed(1)).toBe(true);
        expect(changed(1)).toBe(false);
    });

    it('ignores a payload without a version', () => {
        const changed = versionWatch();

        changed('a');

        expect(changed(undefined)).toBe(false);
        expect(changed(null)).toBe(false);
        expect(changed('a')).toBe(false);
        expect(changed('b')).toBe(true);
    });
});
