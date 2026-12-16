import { xsrfHeader } from '@/Support/csrf';

export async function notificationRequest(url, method = 'GET') {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', ...(method === 'GET' ? {} : xsrfHeader()) },
    });

    if (! response.ok) throw new Error(`${method} ${url} answered ${response.status}`);

    return response.json();
}

/** Marks the line clicked without waiting, so the visit is not held up. */
export function markNotificationRead(item) {
    if (item.read) return;

    item.read = true;
    notificationRequest(`/notifications/${item.id}/read`, 'POST').catch((error) => console.error(error));
}
