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
    // The browser sets the multipart Content-Type (with its boundary) for FormData.
    const isFormData = options.body instanceof FormData;

    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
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

/** `?search=..&filter=..&page=..`, leaving out empty values. */
function listQuery({ search, filter, page } = {}) {
    const params = new URLSearchParams();
    if (search?.trim()) {
        params.set('search', search.trim());
    }
    if (filter && filter !== 'all') {
        params.set('filter', filter);
    }
    if (page && page > 1) {
        params.set('page', page);
    }
    const query = params.toString();
    return query ? `?${query}` : '';
}

/**
 * One page (50) of everything that reached the company mailbox, newest first:
 * { emails, has_more, unread_count }. `filter` is 'all' or 'unread'.
 */
export async function fetchInbox(query) {
    return requestJson(`/api/mailbox/inbox${listQuery(query)}`);
}

/**
 * Reads new mail from the mailbox (the server does this at most every 30
 * seconds), then returns the first Inbox page as fetchInbox does, plus
 * `error`: why the mailbox could not be read, if it could not.
 */
export async function checkInbox({ search, filter } = {}) {
    await ensureCsrfCookie();
    return requestJson(`/api/mailbox/inbox/check${listQuery({ search, filter })}`, { method: 'POST' });
}

/** Marks an Inbox email read: { email, unread_count }. */
export async function markInboxEmailRead(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/mailbox/inbox/${id}/read`, { method: 'PATCH' });
}

/**
 * Answers an Inbox email. `fields` is { to: [emails], cc: [emails], subject,
 * message, files: [File] }; the server quotes the email under the message.
 * Resolves to { email }: the sent email for the Sent folder. When the mail
 * server refuses it (502), the error's payload has the failed `email`.
 */
export async function replyToInboxEmail(id, fields) {
    await ensureCsrfCookie();

    const data = new FormData();
    (fields.to ?? []).forEach((email) => data.append('to[]', email));
    (fields.cc ?? []).forEach((email) => data.append('cc[]', email));
    data.append('subject', fields.subject);
    data.append('message', fields.message);
    (fields.files ?? []).forEach((file) => data.append('files[]', file));

    return requestJson(`/api/mailbox/inbox/${id}/reply`, { method: 'POST', body: data });
}

/** Downloads a file that came with an Inbox email. */
export function inboxFileUrl(id, index) {
    return `/api/mailbox/inbox/${id}/attachments/${index}`;
}

/**
 * One page (50) of the emails sent to suppliers from every order, newest
 * first: { emails, has_more }. `filter` is 'all', 'mine' or 'failed'.
 */
export async function fetchSent(query) {
    return requestJson(`/api/mailbox/sent${listQuery(query)}`);
}

/** One sent email with the replies to it: { email, replies }. */
export async function fetchSentEmail(id) {
    return requestJson(`/api/mailbox/sent/${id}`);
}
