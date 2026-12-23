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
 * The sample sheet: every order CAD has completed (and every order with a
 * sample entry), each with `cad` (null without a CAD entry) and `sample`
 * (null until the sample department enters it).
 */
export async function fetchSampleSheet() {
    const payload = await requestJson('/api/samples');
    return Array.isArray(payload?.orders) ? payload.orders : [];
}

export async function fetchSample(id) {
    return requestJson(`/api/samples/${id}`);
}

/** The orders the forms pick from, each with sample_id (null without an entry). */
export async function fetchSampleOrders() {
    const payload = await requestJson('/api/samples/options');
    return Array.isArray(payload?.orders) ? payload.orders : [];
}

/**
 * Beside the add and edit forms, for the picked order: { order_details,
 * ie_technical, cad_entry (each null without), history (of its sample entry,
 * newest first) }.
 */
export async function fetchSampleOrderContext(orderId) {
    return requestJson(`/api/samples/orders/${orderId}`);
}

/** `fields` is what formToPayload() returns. */
export async function createSample(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/samples', {
        method: 'POST',
        body: JSON.stringify(fields),
    });
}

export async function updateSample(id, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/samples/${id}`, {
        method: 'PUT',
        body: JSON.stringify(fields),
    });
}

export async function deleteSample(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/samples/${id}`, {
        method: 'DELETE',
    });
}
