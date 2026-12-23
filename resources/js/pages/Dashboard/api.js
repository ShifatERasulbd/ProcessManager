/** How many orders are waiting at each stage: { total, pending: { approval, sourcing, ie_technical, cad, sample } }. */
export async function fetchPendingOrders() {
    const response = await fetch('/api/dashboard/pending-orders', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(payload?.message || 'Failed to load the pending orders.');
        error.status = response.status;
        throw error;
    }

    return {
        total: Number(payload?.total) || 0,
        pending: payload?.pending ?? {},
    };
}

/**
 * The cards at the top, each only when the user may see its list: { users,
 * buyers, suppliers: { total, by_category: [{ id, name, count }],
 * uncategorized } }.
 */
export async function fetchDashboardSummary() {
    const response = await fetch('/api/dashboard/summary', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(payload?.message || 'Failed to load the dashboard.');
        error.status = response.status;
        throw error;
    }

    return payload ?? {};
}

/**
 * The order tracker: { can: { ie, cad, samples }, orders }, where each order
 * stands at every department, the latest update first (see
 * DashboardController::orderProgress). A department the user may not see is
 * null on each order.
 */
export async function fetchOrderProgress() {
    const response = await fetch('/api/dashboard/order-progress', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const error = new Error(payload?.message || 'Failed to load the order tracker.');
        error.status = response.status;
        throw error;
    }

    return {
        can: payload?.can ?? {},
        orders: Array.isArray(payload?.orders) ? payload.orders : [],
    };
}
