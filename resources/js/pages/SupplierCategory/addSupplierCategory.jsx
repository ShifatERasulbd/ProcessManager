import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import SupplierCategoryForm from '@/components/supplierCategory/form';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createSupplierCategory } from './api';

export default function AddSupplierCategory() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState({ name: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Supplier Category');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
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
            const { record, created } = await createSupplierCategory(name);

            if (!created) {
                setErrors({ name: [`"${record.name}" is already in the category list.`] });
                return;
            }

            toast.success('Supplier category created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/supplier-category');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create supplier category.';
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
                backTo="/supplier-category"
                backLabel="Back to Supplier Categories"
                eyebrow="Supplier Management"
                title="Add Supplier Category"
                description="Add a category so it can be picked on suppliers."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <SupplierCategoryForm
                form={form}
                errors={errors}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/supplier-category')}
                isSubmitting={isSubmitting}
                submitLabel="Create Category"
                submittingLabel="Creating..."
            />
        </div>
    );
}
