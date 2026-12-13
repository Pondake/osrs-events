const AUTH_PAGES = /^\/(login|register|forgot-password|reset-password|locked)(\/|\?|$)/;

/** The login page, sending the visitor back to `url` afterwards (see RemembersReturnPath). */
export function loginHref(url) {
    if (!url || !url.startsWith('/') || AUTH_PAGES.test(url)) {
        return '/login';
    }

    return `/login?return=${encodeURIComponent(url)}`;
}
