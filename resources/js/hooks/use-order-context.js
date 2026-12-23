import { useEffect, useState } from 'react';

/**
 * What a form's side panel shows for the order picked in it, loaded with
 * `fetchContext(orderId)` (a function that stays the same between renders)
 * and again whenever another order is picked. `orderId` empty: nothing to
 * show. A 404 reads as `notFoundMessage`.
 */
export function useOrderContext(fetchContext, orderId, notFoundMessage = 'This order does not exist or was deleted.') {
    const [loaded, setLoaded] = useState({ orderId: null, context: null, error: '' });

    useEffect(() => {
        if (!orderId) {
            return undefined;
        }

        let ignore = false;

        fetchContext(orderId).then(
            (context) => {
                if (!ignore) {
                    setLoaded({ orderId, context, error: '' });
                }
            },
            (error) => {
                if (!ignore) {
                    setLoaded({
                        orderId,
                        context: null,
                        error: error.status === 404 ? notFoundMessage : error.message || 'Failed to load the order.',
                    });
                }
            },
        );

        return () => {
            ignore = true;
        };
    }, [fetchContext, orderId, notFoundMessage]);

    // What was loaded for another order is not shown.
    const isCurrent = Boolean(orderId) && String(loaded.orderId) === String(orderId);

    return {
        context: isCurrent ? loaded.context : null,
        error: isCurrent ? loaded.error : '',
        isLoading: Boolean(orderId) && !isCurrent,
    };
}
