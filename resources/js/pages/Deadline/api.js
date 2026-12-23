async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
        ...options,
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(payload?.message || 'Request failed');
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/**
 * Every order with its deadlines, newest inquiry first, and the days an
 * order has without its own: { orders, standard: { ie_days, cad_days } }.
 * An order's ie_days and cad_days are null while it has the standard days.
 */
export async function fetchDeadlines() {
    const payload = await requestJson('/api/deadlines');
    return {
        orders: Array.isArray(payload?.orders) ? payload.orders : [],
        standard: payload?.standard ?? null,
    };
}

/** One order with its deadlines: { order, standard }. */
export async function fetchDeadline(orderId) {
    return requestJson(`/api/deadlines/${orderId}`);
}

/** Gives an order with the standard days its own: `fields` is { order_id, ie_days, cad_days }. Resolves to { order, standard }. */
export async function createDeadline(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/deadlines', { method: 'POST', body: JSON.stringify(fields) });
}

/** `fields`: { ie_days, cad_days }, null for the standard days. Resolves to { order, standard }. */
export async function updateDeadline(orderId, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/deadlines/${orderId}`, { method: 'PUT', body: JSON.stringify(fields) });
}

/** Takes the order back to the standard days; resolves to { message }. */
export async function deleteDeadline(orderId) {
    await ensureCsrfCookie();
    return requestJson(`/api/deadlines/${orderId}`, { method: 'DELETE' });
}
