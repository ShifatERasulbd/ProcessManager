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
        const error = new Error(payload?.message || 'Request failed');
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return { status: response.status, payload };
}

async function requestJson(url, options = {}) {
    return (await sendJson(url, options)).payload;
}

/** Every supplier category, by name, each with its `suppliers_count`. */
export async function fetchSupplierCategories() {
    const payload = await requestJson('/api/supplier-categories');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchSupplierCategory(id) {
    return requestJson(`/api/supplier-categories/${id}`);
}

/**
 * Adds a category. If the name is already in the list (ignoring case) the
 * server returns that record instead of a duplicate: `created` is false then.
 */
export async function createSupplierCategory(name) {
    await ensureCsrfCookie();
    const { status, payload } = await sendJson('/api/supplier-categories', {
        method: 'POST',
        body: JSON.stringify({ name }),
    });

    return { record: payload, created: status === 201 };
}

export async function updateSupplierCategory(id, name) {
    await ensureCsrfCookie();
    return requestJson(`/api/supplier-categories/${id}`, {
        method: 'PUT',
        body: JSON.stringify({ name }),
    });
}

export async function deleteSupplierCategory(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/supplier-categories/${id}`, {
        method: 'DELETE',
    });
}
