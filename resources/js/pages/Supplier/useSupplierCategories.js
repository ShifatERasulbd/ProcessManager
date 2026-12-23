import { useCallback, useEffect, useState } from 'react';

import { useAppContext } from '@/context/AppContext';
import { createSupplierCategory, fetchSupplierCategories } from '@/pages/SupplierCategory/api';

/**
 * The supplier category list for the supplier form. `onCreateCategory(name)`
 * adds a category (or finds the one already named so) and resolves to
 * { id, name }; it is undefined for users who may not add categories (they
 * need to be able to add or edit suppliers, or to add categories).
 */
export function useSupplierCategories() {
    const { can } = useAppContext();
    const [categories, setCategories] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setError('');

            try {
                const data = await fetchSupplierCategories();
                if (!ignore) {
                    setCategories(data.map(({ id, name }) => ({ id, name })));
                }
            } catch (loadError) {
                if (!ignore) {
                    setError(loadError.message || 'Failed to load the supplier categories.');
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

    const addCategory = useCallback(async (name) => {
        const { record } = await createSupplierCategory(name);
        const category = { id: record.id, name: record.name };
        setCategories((previous) =>
            [...previous.filter((entry) => entry.id !== category.id), category].sort((a, b) => a.name.localeCompare(b.name)),
        );
        return category;
    }, []);

    const canAdd = can('create-supplier-categories') || can('create-suppliers') || can('update-suppliers');

    return {
        categories,
        isLoading,
        error,
        onCreateCategory: canAdd ? addCategory : undefined,
    };
}
