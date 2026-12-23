import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import SupplierCategoryForm from '@/components/supplierCategory/form';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { formatAddedOn } from '@/components/supplier/table';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchSupplierCategory, updateSupplierCategory } from './api';

const supplierCount = (count) => (count === 1 ? '1 supplier' : `${count} suppliers`);

export default function EditSupplierCategory() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [category, setCategory] = useState(null);
    const [form, setForm] = useState({ name: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Supplier Category');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadCategory() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchSupplierCategory(id);
                if (!ignore) {
                    setCategory(data);
                    setForm({ name: data.name });
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This category does not exist or was deleted.'
                            : error.message || 'Failed to load supplier category.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadCategory();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const isDirty = category !== null && form.name !== category.name;
    const suppliersCount = category?.suppliers_count ?? 0;

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (category) {
            setForm({ name: category.name });
        }
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const name = form.name.trim();
        if (!name) {
            setErrors({ name: ['The category name is required.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await updateSupplierCategory(id, name);

            toast.success('Supplier category updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/supplier-category');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update supplier category.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const note = category
        ? `Added${category.creator?.name ? ` by ${category.creator.name}` : ''} on ${formatAddedOn(category.created_at)}`
        : '';

    return (
        <div className="space-y-6">
            <PageHeader
                backTo="/supplier-category"
                backLabel="Back to Supplier Categories"
                eyebrow="Supplier Management"
                title="Edit Supplier Category"
                description={
                    category ? `${category.name} · used by ${supplierCount(suppliersCount)}` : 'Change the name of a supplier category.'
                }
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading supplier category..." />
            ) : (
                category && (
                    <SupplierCategoryForm
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/supplier-category')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                        submitLabel="Update Category"
                        submittingLabel="Updating..."
                        hint={
                            suppliersCount > 0
                                ? `Renaming also changes the category shown on the ${suppliersCount === 1 ? 'supplier' : `${suppliersCount} suppliers`} in it.`
                                : undefined
                        }
                        note={note}
                    />
                )
            )}
        </div>
    );
}
