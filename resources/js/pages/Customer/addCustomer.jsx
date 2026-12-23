import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import CustomerForm from '@/components/customer/customerForm';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createCustomer } from './api';

export default function AddCustomer() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState({ name: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Customer');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const name = form.name.trim();
        if (!name) {
            setErrors({ name: ['The customer name is required.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const { record, created } = await createCustomer(name);

            if (!created) {
                setErrors({ name: [`"${record.name}" is already in the customer list.`] });
                return;
            }

            toast.success('Customer created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/customer');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create customer.';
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
                backTo="/customer"
                backLabel="Back to Customers"
                eyebrow="Customer Management"
                title="Add Customer"
                description="Add a customer so it can be picked on orders."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <CustomerForm
                mode="create"
                form={form}
                errors={errors}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/customer')}
                isSubmitting={isSubmitting}
            />
        </div>
    );
}
