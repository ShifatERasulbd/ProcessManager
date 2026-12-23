import { useEffect, useState } from 'react';

import { fetchSuperiors } from './api';

/**
 * The users with the Superior role, which the approval email forms'
 * "Superior" picker offers, as [{ id, name, email }]. A failed load leaves the list empty and sets `error`;
 * the email can still be typed by hand.
 */
export function useSuperiors() {
    const [superiors, setSuperiors] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setError('');

            try {
                const data = await fetchSuperiors();
                if (!ignore) {
                    setSuperiors(data);
                }
            } catch (loadError) {
                if (!ignore) {
                    setError(loadError.message || 'Failed to load users.');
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

    return { superiors, isLoading, error };
}
