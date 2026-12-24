import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { replaceToast } from '@/Support/replaceToast';

let toast;

beforeEach(() => {
    vi.useFakeTimers();
    toast = { toasts: { value: [] }, add: vi.fn() };
});

afterEach(() => vi.useRealTimers());

it('restarts the timer of a toast that is still on screen', () => {
    toast.toasts.value = [{ id: 'save', open: true, duration: 5000 }];
    replaceToast(toast, { id: 'save', title: 'Second' });

    expect(toast.add).toHaveBeenCalledExactlyOnceWith({ id: 'save', title: 'Second', duration: 5001 });
});

it('waits for a toast that is fading out', () => {
    toast.toasts.value = [{ id: 'save', open: false, duration: 5000 }];
    replaceToast(toast, { id: 'save', title: 'Second' });
    expect(toast.add).not.toHaveBeenCalled();

    toast.toasts.value = [];
    vi.advanceTimersByTime(200);
    expect(toast.add).toHaveBeenCalledExactlyOnceWith({ id: 'save', title: 'Second', duration: 5000 });
});

it('keeps a duration of its own', () => {
    replaceToast(toast, { id: 'update', duration: 0 });

    expect(toast.add).toHaveBeenCalledWith({ id: 'update', duration: 0 });
});
