/**
 * Everything the user may see that matches `query`, as the server read it:
 * { query, understood: [{ type, label, value, key? }], ignored, groups: [{ key, label, total,
 * url, items: [{ kind, id, title, subtitle, url, exact, matched, badges,
 * steps?, actions }] }] }. `signal` cancels a search the user typed past.
 */
export async function searchEverything(query, signal) {
    const response = await fetch(`/api/search?${new URLSearchParams({ q: query })}`, {
        credentials: 'include',
        signal,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(payload?.message || 'The search failed. Try again.');
        error.status = response.status;
        throw error;
    }

    return {
        query: payload?.query ?? query,
        understood: Array.isArray(payload?.understood) ? payload.understood : [],
        // Words found in no record, left out so the rest could be found.
        ignored: Array.isArray(payload?.ignored) ? payload.ignored : [],
        groups: Array.isArray(payload?.groups) ? payload.groups : [],
    };
}
