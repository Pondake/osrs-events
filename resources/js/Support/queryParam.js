/** Reads a one-off query parameter and drops it from the address bar, so a reload doesn't act on it again. */
export function takeQueryParam(name) {
    const url = new URL(window.location.href);
    const value = url.searchParams.get(name);

    if (value === null) return null;

    url.searchParams.delete(name);
    window.history.replaceState(window.history.state, '', url);

    return value;
}
