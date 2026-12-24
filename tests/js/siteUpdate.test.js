import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createUpdateWait, planFor, siteIsUp } from '@/Support/siteUpdate';

const click = { method: 'get', url: new URL('https://site.test/events') };
const save = { method: 'post', url: new URL('https://site.test/events') };
let answer;

beforeEach(() => {
    vi.useFakeTimers();
    answer = 503;
    vi.stubGlobal('fetch', vi.fn(async () => {
        if (answer === null) throw new TypeError('Failed to fetch');

        return { status: answer };
    }));
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

it.each([[204, true], [404, true], [503, false], [502, false], [null, false]])('reads %s as up: %s', async (status, up) => {
    answer = status;
    expect(await siteIsUp()).toBe(up);
});

it('opens a clicked page, leaves a failed save alone and refreshes for the rest', () => {
    expect(planFor(click)).toEqual({ kind: 'open', url: 'https://site.test/events' });
    expect(planFor(save)).toEqual({ kind: 'retry' });
    expect(planFor(null)).toEqual({ kind: 'refresh' });
});

it('keeps asking until the site is back, and reports that once', async () => {
    const onBack = vi.fn();
    createUpdateWait({ onWaiting: vi.fn(), onBack })(planFor(click));

    await vi.advanceTimersByTimeAsync(9500);
    expect(onBack).not.toHaveBeenCalled();
    expect(fetch).toHaveBeenCalledTimes(3);

    answer = 204;
    await vi.advanceTimersByTimeAsync(9000);
    expect(onBack).toHaveBeenCalledExactlyOnceWith(planFor(click));
});

it('lets a click replace the plan, but not a background request', async () => {
    const onBack = vi.fn();
    const wait = createUpdateWait({ onWaiting: vi.fn(), onBack });

    wait(planFor(null));
    wait(planFor(save));
    wait(planFor(null));

    answer = 204;
    await vi.advanceTimersByTimeAsync(3000);
    expect(onBack).toHaveBeenCalledExactlyOnceWith({ kind: 'retry' });
});
