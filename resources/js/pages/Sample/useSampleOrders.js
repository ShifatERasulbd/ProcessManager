import { useEffect, useState } from 'react';

import { fetchSampleOrders } from './api';

/** The orders a new sample may be submitted for: those without one. */
export function useSampleOrders() {
    const [allOrders, setAllOrders] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setError('');

            try {
                const orders = await fetchSampleOrders();
                if (!ignore) {
                    setAllOrders(orders);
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

    const orders = allOrders.filter((order) => order.sample_id === null);

    return { orders, isLoading, error };
}
