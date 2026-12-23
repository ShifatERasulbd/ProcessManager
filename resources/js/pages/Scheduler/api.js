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
 * Whether "php artisan schedule:work" is running: { running, worker, last_run_at,
 * scheduler_active, runs_elsewhere, cannot_start, php_binary, command, cron, log }.
 */
export async function fetchSchedulerStatus() {
    return requestJson('/api/scheduler');
}

/**
 * Starts the scheduler in the background; resolves to the status. When it
 * cannot (409), the error's payload is the status plus `message`.
 */
export async function startScheduler() {
    await ensureCsrfCookie();
    return requestJson('/api/scheduler/start', { method: 'POST' });
}

export async function stopScheduler() {
    await ensureCsrfCookie();
    return requestJson('/api/scheduler/stop', { method: 'POST' });
}
