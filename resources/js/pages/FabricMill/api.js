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

/** Every fabric mill, in name order, each with `cad_entries_count`. */
export async function fetchFabricMills() {
    const payload = await requestJson('/api/fabric-mills');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchFabricMill(id) {
    return requestJson(`/api/fabric-mills/${id}`);
}

/** `fields` is { name, contact_person, email, phone, address }. */
export async function createFabricMill(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/fabric-mills', {
        method: 'POST',
        body: JSON.stringify(fields),
    });
}

export async function updateFabricMill(id, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/fabric-mills/${id}`, {
        method: 'PUT',
        body: JSON.stringify(fields),
    });
}

export async function deleteFabricMill(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/fabric-mills/${id}`, {
        method: 'DELETE',
    });
}
