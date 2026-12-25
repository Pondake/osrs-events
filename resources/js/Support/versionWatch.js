/**
 * Tells a changed version from the first one heard. The first message on a
 * live channel is the state the server has now, so it never counts as a change;
 * a reconnect repeats the last version and does not either.
 */
export function versionWatch() {
    let seen = null;

    return (version) => {
        if (version === null || version === undefined) return false;

        const changed = seen !== null && version !== seen;
        seen = version;

        return changed;
    };
}
