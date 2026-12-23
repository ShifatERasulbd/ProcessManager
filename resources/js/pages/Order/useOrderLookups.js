import { useEffect, useState } from 'react';
import { toast } from 'sonner';

import { createBuyingOffice, fetchBuyingOffices } from '@/pages/BuyingOffice/api';
import { createCustomer, fetchCustomers } from '@/pages/Customer/api';

const byName = (a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' });

/**
 * The buying office and customer lists the order forms pick from, plus
 * helpers that add a new name to the database and to the list.
 */
export function useOrderLookups() {
    const [buyingOffices, setBuyingOffices] = useState([]);
    const [customers, setCustomers] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let ignore = false;

        Promise.all([fetchBuyingOffices(), fetchCustomers()])
            .then(([offices, customerList]) => {
                if (!ignore) {
                    setBuyingOffices(offices);
                    setCustomers(customerList);
                }
            })
            .catch((loadError) => {
                if (!ignore) {
                    setError(loadError.message || 'Failed to load buying offices and customers.');
                }
            })
            .finally(() => {
                if (!ignore) {
                    setIsLoading(false);
                }
            });

        return () => {
            ignore = true;
        };
    }, []);

    // Saves the name (the server returns the existing record if it is already
    // there) and puts it in the list, kept in name order.
    const makeAdder = (create, list, setList, label) => async (name) => {
        const { record } = await create(name);

        if (!list.some((item) => item.id === record.id)) {
            setList((previous) => [...previous.filter((item) => item.id !== record.id), record].sort(byName));
            toast.success(`${label} "${record.name}" added.`, { style: { color: '#16a34a' } });
        }

        return record;
    };

    const addBuyingOffice = makeAdder(createBuyingOffice, buyingOffices, setBuyingOffices, 'Buying office');
    const addCustomer = makeAdder(createCustomer, customers, setCustomers, 'Customer');

    return { buyingOffices, customers, isLoading, error, addBuyingOffice, addCustomer };
}
