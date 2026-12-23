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
 * The page's status: { schedule: { enabled, times, days }, timezone,
 * max_times, saved_at, saved_by, next_run_at, last_run, pending:
 * [{ merchandiser, orders }], scheduler_running }.
 */
export async function fetchSourcingReminders() {
    return requestJson('/api/sourcing-reminders');
}

/** `schedule` is { enabled, times: ["HH:MM"], days: [0-6] }. Resolves to the status. */
export async function saveSourcingReminderSchedule(schedule) {
    await ensureCsrfCookie();
    return requestJson('/api/sourcing-reminders', {
        method: 'PUT',
        body: JSON.stringify(schedule),
    });
}

/** Sends the reminders now. Resolves to { run, ...status }. */
export async function sendSourcingRemindersNow() {
    await ensureCsrfCookie();
    return requestJson('/api/sourcing-reminders/send', { method: 'POST' });
}
