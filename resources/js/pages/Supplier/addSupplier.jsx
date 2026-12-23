import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import SupplierForm from '@/components/supplier/supplierForm';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createSupplier } from './api';
import { useSupplierCategories } from './useSupplierCategories';
import { EMPTY_SUPPLIER, trimSupplierForm, validateSupplier } from './validation';

export default function AddSupplier() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();
    const { categories, isLoading: categoriesLoading, error: categoriesError, onCreateCategory } = useSupplierCategories();

    const [form, setForm] = useState(EMPTY_SUPPLIER);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Supplier');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const fields = trimSupplierForm(form);
        const clientErrors = validateSupplier(fields);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await createSupplier(fields);

            toast.success('Supplier created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/supplier');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create supplier.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="space-y-6">
            <PageHeader
                backTo="/supplier"
                backLabel="Back to Suppliers"
                eyebrow="Supplier Management"
                title="Add Supplier"
                description="Add a supplier and the details for reaching them."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <SupplierForm
                mode="create"
                form={form}
                errors={errors}
                categories={categories}
                categoriesLoading={categoriesLoading}
                categoriesError={categoriesError}
                onCreateCategory={onCreateCategory}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/supplier')}
                isSubmitting={isSubmitting}
            />
        </div>
    );
}
