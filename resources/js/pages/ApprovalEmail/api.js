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
        const message = payload?.message || 'Request failed';
        const error = new Error(message);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

export async function fetchApprovalEmails() {
    const payload = await requestJson('/api/approval-email');
    return Array.isArray(payload) ? payload : [];
}

/** The users with the Superior role, for the "Superior" picker: [{ id, name, email }], by name. */
export async function fetchSuperiors() {
    const payload = await requestJson('/api/approval-email/superiors');
    return Array.isArray(payload) ? payload : [];
}

/**
 * Adds the email of every user with the Superior role to the approval list.
 * Resolves to { added: [approvalEmail], already_listed: [email], superiors: count }.
 */
export async function addSuperiorEmails() {
    await ensureCsrfCookie();
    return requestJson('/api/approval-email/superiors', { method: 'POST' });
}

export async function fetchApprovalEmail(id) {
    return requestJson(`/api/approval-email/${id}`);
}

export async function createApprovalEmail(email) {
    await ensureCsrfCookie();
    return requestJson('/api/approval-email', {
        method: 'POST',
        body: JSON.stringify({ email }),
    });
}

export async function updateApprovalEmail(id, email) {
    await ensureCsrfCookie();
    return requestJson(`/api/approval-email/${id}`, {
        method: 'PUT',
        body: JSON.stringify({ email }),
    });
}

export async function deleteApprovalEmail(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/approval-email/${id}`, {
        method: 'DELETE',
    });
}
