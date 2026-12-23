async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
}

/** Sends the request and resolves to { status, payload }; throws on an error status. */
async function sendJson(url, options = {}) {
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
        const message = payload?.message || 'Request failed';
        const error = new Error(message);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return { status: response.status, payload };
}

async function requestJson(url, options = {}) {
    return (await sendJson(url, options)).payload;
}

export async function fetchCustomers() {
    const payload = await requestJson('/api/customers');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchCustomer(id) {
    return requestJson(`/api/customers/${id}`);
}

/**
 * Adds a customer. If the name is already in the list the server returns
 * that record instead of a duplicate: `created` is false then.
 */
export async function createCustomer(name) {
    await ensureCsrfCookie();
    const { status, payload } = await sendJson('/api/customers', {
        method: 'POST',
        body: JSON.stringify({ name }),
    });

    return { record: payload, created: status === 201 };
}

export async function updateCustomer(id, name) {
    await ensureCsrfCookie();
    return requestJson(`/api/customers/${id}`, {
        method: 'PUT',
        body: JSON.stringify({ name }),
    });
}

export async function deleteCustomer(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/customers/${id}`, {
        method: 'DELETE',
    });
}
