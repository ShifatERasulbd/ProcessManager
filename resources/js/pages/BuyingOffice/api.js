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

export async function fetchBuyingOffices() {
    const payload = await requestJson('/api/buying-offices');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchBuyingOffice(id) {
    return requestJson(`/api/buying-offices/${id}`);
}

/**
 * Adds a buying office: `fields` is { name, contact_person, email, phone,
 * address }, or just its name (as the order form adds one). If the name is
 * already in the list the server returns that record, unchanged, instead of
 * a duplicate: `created` is false then.
 */
export async function createBuyingOffice(fields) {
    await ensureCsrfCookie();
    const { status, payload } = await sendJson('/api/buying-offices', {
        method: 'POST',
        body: JSON.stringify(typeof fields === 'string' ? { name: fields } : fields),
    });

    return { record: payload, created: status === 201 };
}

/** Saves its name, contact person, email, phone and address. */
export async function updateBuyingOffice(id, fields) {
    await ensureCsrfCookie();
    return requestJson(`/api/buying-offices/${id}`, {
        method: 'PUT',
        body: JSON.stringify(fields),
    });
}

export async function deleteBuyingOffice(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/buying-offices/${id}`, {
        method: 'DELETE',
    });
}
