import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import SupplierForm from '@/components/supplier/supplierForm';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchSupplier, updateSupplier } from './api';
import { useSupplierCategories } from './useSupplierCategories';
import { EMPTY_SUPPLIER, SUPPLIER_FIELDS, toSupplierForm, trimSupplierForm, validateSupplier } from './validation';

export default function EditSupplier() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();
    const { categories, isLoading: categoriesLoading, error: categoriesError, onCreateCategory } = useSupplierCategories();

    const [supplier, setSupplier] = useState(null);
    const [form, setForm] = useState(EMPTY_SUPPLIER);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Supplier');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadSupplier() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchSupplier(id);
                if (!ignore) {
                    setSupplier(data);
                    setForm(toSupplierForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This supplier does not exist or was deleted.'
                            : error.message || 'Failed to load supplier.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadSupplier();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const saved = toSupplierForm(supplier);
    const isDirty = supplier !== null && SUPPLIER_FIELDS.some((field) => form[field] !== saved[field]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (supplier) {
            setForm(toSupplierForm(supplier));
        }
        setErrors({});
        setRequestError('');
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
            await updateSupplier(id, fields);

            toast.success('Supplier updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/supplier');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update supplier.';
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
                title="Edit Supplier"
                description={supplier ? supplier.name : 'Change a supplier and its contact details.'}
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading supplier..." />
            ) : (
                supplier && (
                    <SupplierForm
                        mode="edit"
                        supplier={supplier}
                        form={form}
                        errors={errors}
                        categories={categories}
                        categoriesLoading={categoriesLoading}
                        categoriesError={categoriesError}
                        onCreateCategory={onCreateCategory}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/supplier')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
