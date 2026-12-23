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
 * Every order with its IE Technical procedure (`ie_technical`, null until
 * started), newest inquiry first: { orders, default_deadline_days }.
 */
export async function fetchIeTechnicalOrders() {
    return requestJson('/api/ie-technical');
}

/** One order with its procedure: { order, default_deadline_days, my_signature_url } (the user's own signature, or null). */
export async function fetchIeTechnical(orderId) {
    return requestJson(`/api/ie-technical/${orderId}`);
}

/**
 * Saves the order's procedure (blank SMV & CM are cleared); resolves to
 * { order, default_deadline_days, my_signature_url, notification }.
 * `useMySignature` signs the authorization with the signature saved on the
 * user's account; `removeSignature` takes the saved signature off.
 */
export async function saveIeTechnical(orderId, values, { useMySignature = false, removeSignature = false } = {}) {
    await ensureCsrfCookie();
    return requestJson(`/api/ie-technical/${orderId}`, {
        method: 'PUT',
        body: JSON.stringify({ ...values, use_my_signature: useMySignature, remove_signature: removeSignature }),
    });
}
