import { router } from '@inertiajs/vue3';

const withoutTokens = (address) => address?.replace(/(\/reset-password\/|\/join\/)[^/?#]+/, '$1token');

/**
 * Decides what the Umami script from app.blade.php may send.
 *
 * The server leaves the script out for admins, but signing in happens without
 * a full page load, so a script that was already there would keep counting.
 */
export function installUmami() {
    let isAdmin = false;

    router.on('navigate', (event) => {
        isAdmin = Boolean(event.detail.page.props.auth?.user?.isAdmin);
    });

    // No page title: it can be the name of a private event.
    window.umamiBeforeSend = (type, payload) => (isAdmin ? null : {
        ...payload,
        title: undefined,
        url: withoutTokens(payload.url),
        referrer: withoutTokens(payload.referrer),
    });
}
