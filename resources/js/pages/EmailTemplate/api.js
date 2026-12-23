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
 * Every email template: { templates: [{ key, name, group, to, when, from,
 * fields: [{ key, label, hint, required, max, multiline }], placeholders:
 * [{ name, description }], includes, text, defaults, customized,
 * updated_at, updated_by }] }.
 */
export async function fetchEmailTemplates() {
    return requestJson('/api/email-templates');
}

/** `text` is { field: value }. Resolves to { template }. */
export async function saveEmailTemplate(key, text) {
    await ensureCsrfCookie();
    return requestJson(`/api/email-templates/${key}`, {
        method: 'PUT',
        body: JSON.stringify(text),
    });
}

/** The email drawn with `text`, not saved: { subject, html }. */
export async function previewEmailTemplate(key, text, signal) {
    await ensureCsrfCookie();
    return requestJson(`/api/email-templates/${key}/preview`, {
        method: 'POST',
        body: JSON.stringify(text),
        signal,
    });
}
