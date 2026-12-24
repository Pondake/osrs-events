import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope } from 'vue';
import { useReplay } from '@/Composables/useReplay';
import { hasSettledWinner } from '@/Support/board';

describe('the end of a replay', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    const build = () => {
        const onEnd = vi.fn();
        const replay = effectScope().run(() => useReplay({ stepMs: 100, keyOf: (s) => s.id, onStep: () => {}, onSeek: () => {}, onEnd }));
        replay.start([{ id: 'a' }, { id: 'b' }]);

        return { replay, onEnd };
    };

    it('is told once the last step has had its time, and only once', () => {
        const { replay, onEnd } = build();
        vi.advanceTimersByTime(200);
        expect(onEnd).not.toHaveBeenCalled();
        vi.advanceTimersByTime(100);
        expect(onEnd).toHaveBeenCalledOnce();
        expect(replay.playing.value).toBe(false);

        replay.toggle();
        vi.advanceTimersByTime(1000);
        expect(onEnd).toHaveBeenCalledOnce();
    });

    it('is not told when somebody drags to the end or closes it', () => {
        const dragged = build();
        dragged.replay.seek(2);
        vi.advanceTimersByTime(1000);
        expect(dragged.onEnd).not.toHaveBeenCalled();

        const closed = build();
        vi.advanceTimersByTime(200);
        closed.replay.close();
        vi.advanceTimersByTime(1000);
        expect(closed.onEnd).not.toHaveBeenCalled();
    });
});

describe('hasSettledWinner', () => {
    it('waits until first place can no longer change', () => {
        expect(hasSettledWinner([])).toBe(false);
        expect(hasSettledWinner([{ provisional: true }])).toBe(false);
        expect(hasSettledWinner([{ provisional: false }])).toBe(true);
    });
});
