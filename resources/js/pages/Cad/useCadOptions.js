import { useEffect, useState } from 'react';

import { fetchCadOptions } from './api';

/**
 * The orders a CAD entry may be tagged to: orders without an entry, plus the
 * one of `entryId` (when editing), each with the day CAD was asked (the day
 * the order was created) and CAD's deadline in days; and the signature saved
 * on the user's account to sign with (`mySignatureUrl`, null without one).
 */
export function useCadOptions(entryId = null) {
    const [allOrders, setAllOrders] = useState([]);
    const [mySignatureUrl, setMySignatureUrl] = useState(null);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setError('');

            try {
                const data = await fetchCadOptions();
                if (!ignore) {
                    setAllOrders(data.orders);
                    setMySignatureUrl(data.my_signature_url || null);
                }
            } catch (loadError) {
                if (!ignore) {
                    setError(loadError.message || 'Failed to load the orders.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        load();

        return () => {
            ignore = true;
        };
    }, []);

    const orders = allOrders.filter(
        (order) => order.cad_entry_id === null || (entryId !== null && String(order.cad_entry_id) === String(entryId)),
    );

    return { orders, mySignatureUrl, isLoading, error };
}
