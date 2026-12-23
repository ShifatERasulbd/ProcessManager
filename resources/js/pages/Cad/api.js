async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
}

/** Sends the request and resolves to the JSON payload; throws on an error status. */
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
 * The CAD sheet: every order, from the day it is created, each with
 * `cad_entry` (null until CAD enters it).
 */
export async function fetchCadSheet() {
    const payload = await requestJson('/api/cad');
    return Array.isArray(payload?.orders) ? payload.orders : [];
}

export async function fetchCadEntry(id) {
    return requestJson(`/api/cad/${id}`);
}

/** What the forms pick from: { orders, my_signature_url }, each order with cad_entry_id (null without an entry). */
export async function fetchCadOptions() {
    const payload = await requestJson('/api/cad/options');
    return {
        orders: Array.isArray(payload?.orders) ? payload.orders : [],
        // The signature saved on the user's profile, to sign with (null without one).
        my_signature_url: payload?.my_signature_url || null,
    };
}

/**
 * Beside the add and edit forms, for the picked order: { order_details,
 * ie_technical (null without a record), cad_entry ({ id, completed_at }, null
 * without one), history (of its CAD entry, newest first) }.
 */
export async function fetchCadOrderContext(orderId) {
    return requestJson(`/api/cad/orders/${orderId}`);
}

/** `fields` is what formToPayload() returns. */
export async function createCadEntry(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/cad', {
        method: 'POST',
        body: JSON.stringify(fields),
    });
}

export async function updateCadEntry(id, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/cad/${id}`, {
        method: 'PUT',
        body: JSON.stringify(fields),
    });
}

export async function deleteCadEntry(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/cad/${id}`, {
        method: 'DELETE',
    });
}
