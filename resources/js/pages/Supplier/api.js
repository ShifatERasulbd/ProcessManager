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

export async function fetchSuppliers() {
    const payload = await requestJson('/api/suppliers');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchSupplier(id) {
    return requestJson(`/api/suppliers/${id}`);
}

/** `fields` is { name, supplier_category_id, contact_person, email, phone, address }. */
export async function createSupplier(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/suppliers', {
        method: 'POST',
        body: JSON.stringify(fields),
    });
}

export async function updateSupplier(id, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/suppliers/${id}`, {
        method: 'PUT',
        body: JSON.stringify(fields),
    });
}

export async function deleteSupplier(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/suppliers/${id}`, {
        method: 'DELETE',
    });
}
