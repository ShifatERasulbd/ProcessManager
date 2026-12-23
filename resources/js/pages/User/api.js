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
    const isFormData = options.body instanceof FormData;

    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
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

// Arrays go as key[] entries. An empty array is sent as an empty value so the
// server still sees the key (e.g. role_ids: [] removes every role).
function toFormData(data) {
    const formData = new FormData();

    Object.entries(data).forEach(([key, value]) => {
        if (Array.isArray(value)) {
            if (value.length === 0) {
                formData.append(key, '');
            } else {
                value.forEach((item) => formData.append(`${key}[]`, item));
            }
            return;
        }

        if (value === undefined || value === null || value === '') return;
        formData.append(key, value);
    });

    return formData;
}

export async function fetchUsers() {
    const payload = await requestJson('/api/users');
    return Array.isArray(payload) ? payload : [];
}

export async function fetchUser(id) {
    return requestJson(`/api/users/${id}`);
}

export async function createUser(data) {
    await ensureCsrfCookie();

    const isMultipart = data?.avatar instanceof File;
    const body = isMultipart ? toFormData(data) : JSON.stringify(data);

    return requestJson('/api/users', {
        method: 'POST',
        body,
    });
}

export async function updateUser(id, data) {
    await ensureCsrfCookie();

    const isMultipart = data?.avatar instanceof File || data?.signature instanceof File;

    if (isMultipart) {
        const formData = toFormData(data);
        formData.append('_method', 'PUT');

        return requestJson(`/api/users/${id}`, {
            method: 'POST',
            body: formData,
        });
    }

    return requestJson(`/api/users/${id}`, {
        method: 'PUT',
        body: JSON.stringify(data),
    });
}

export async function deleteUser(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/users/${id}`, {
        method: 'DELETE',
    });
}

/*
 * The signed-in user's own mailbox: their supplier emails go out through it.
 * The password is sent when saving but never comes back.
 */

// { account: { host, port, security, username, verified_at } | null, email, microsoft365 }
export async function fetchMailAccount() {
    return requestJson('/api/profile/mail-account');
}

// Signs in to the mailbox to check it, then saves it: { account }. A refused login is a 422 on "connection".
export async function saveMailAccount(fields) {
    await ensureCsrfCookie();
    return requestJson('/api/profile/mail-account', { method: 'PUT', body: JSON.stringify(fields) });
}

export async function disconnectMailAccount() {
    await ensureCsrfCookie();
    return requestJson('/api/profile/mail-account', { method: 'DELETE' });
}

// Sends a test email through the mailbox to the user's own address: { message, to }.
export async function sendMailAccountTest() {
    await ensureCsrfCookie();
    return requestJson('/api/profile/mail-account/test', { method: 'POST' });
}

/** Saves the signed-in user's own signature (a File), replacing any; resolves to { signature_url }. */
export async function saveMySignature(file) {
    const body = new FormData();
    body.append('signature', file);

    await ensureCsrfCookie();
    return requestJson('/api/profile/signature', { method: 'POST', body });
}
