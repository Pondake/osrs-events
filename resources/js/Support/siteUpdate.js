const PROBE = '/api/ping';
const EVERY_MS = 3000;

/**
 * Whether the site is answering again. Maintenance mode is a 503, and a server
 * that is still restarting answers 502 or 504, or nothing at all.
 *
 * Not `/up`: Laravel keeps that one reachable during maintenance.
 */
export async function siteIsUp() {
    try {
        const response = await fetch(PROBE, { cache: 'no-store', signal: AbortSignal.timeout(10_000) });

        return response.status < 500;
    } catch {
        return false;
    }
}

/**
 * What to do with the page once the site is back, from the visit that ran into
 * the update. `visit` is null for a request nobody clicked for.
 */
export function planFor(visit) {
    if (! visit) return { kind: 'refresh' };
    if (visit.method !== 'get') return { kind: 'retry' };

    return { kind: 'open', url: visit.url.href };
}

/**
 * Waits out a deploy. One wait at a time: later failures during the same
 * deploy only change the plan, and something the user did outranks a
 * background request.
 *
 * @param {object} options
 * @param {(plan: object) => void} options.onWaiting
 * @param {(plan: object) => void} options.onBack
 */
export function createUpdateWait({ onWaiting, onBack }) {
    let plan = null;

    async function poll() {
        if (await siteIsUp()) {
            const finished = plan;
            plan = null;
            onBack(finished);

            return;
        }

        setTimeout(poll, EVERY_MS);
    }

    return function wait(next) {
        if (plan && next.kind === 'refresh') return;

        const waiting = plan !== null;
        plan = next;
        onWaiting(plan);

        if (! waiting) setTimeout(poll, EVERY_MS);
    };
}
