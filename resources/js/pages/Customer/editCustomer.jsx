import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import CustomerForm from '@/components/customer/customerForm';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchCustomer, updateCustomer } from './api';

export default function EditCustomer() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [customer, setCustomer] = useState(null);
    const [form, setForm] = useState({ name: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Customer');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadCustomer() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchCustomer(id);
                if (!ignore) {
                    setCustomer(data);
                    setForm({ name: data.name });
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This customer does not exist or was deleted.'
                            : error.message || 'Failed to load customer.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadCustomer();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const isDirty = customer !== null && form.name !== customer.name;
    const ordersCount = customer?.orders_count ?? 0;

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (customer) {
            setForm({ name: customer.name });
        }
        setErrors({});
        setRequestError('');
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
            await updateCustomer(id, name);

            toast.success('Customer updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/customer');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update customer.';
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
                title="Edit Customer"
                description={
                    customer
                        ? `${customer.name} · used on ${ordersCount === 1 ? '1 order' : `${ordersCount} orders`}`
                        : 'Change the name of a customer.'
                }
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading customer..." />
            ) : (
                customer && (
                    <CustomerForm
                        mode="edit"
                        customer={customer}
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/customer')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
