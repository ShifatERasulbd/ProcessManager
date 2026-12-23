import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import AddForm from '@/components/order/addForm';
import { emptyNewOrderForm, validateNewOrder } from '@/components/order/orderOptions';
import { useAppContext } from '@/context/AppContext';
import { scrollToFirstError, withoutError } from '@/lib/form-errors';

import { createOrder, toNewOrderFormData } from './api';
import { useOrderLookups } from './useOrderLookups';
import { useStyleLines } from './useStyleLines';

export default function AddOrder() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const lookups = useOrderLookups();

    const [form, setForm] = useState(emptyNewOrderForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');
    const lineHandlers = useStyleLines(setForm, setErrors);

    useEffect(() => {
        setPageTitle('Create Order');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleReset = () => {
        setForm(emptyNewOrderForm());
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateNewOrder(form);
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            setRequestError('');
            scrollToFirstError();
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const result = await createOrder(toNewOrderFormData(form));
            const count = result?.orders?.length ?? form.styles.length;
            const firstId = result?.orders?.[0]?.id;

            toast.success(count > 1 ? `Order created with ${count} styles.` : 'Order created successfully.', {
                style: { color: '#16a34a' },
            });
            // Next the merchandiser fills in the fabric mill, down and zipper suppliers and prices.
            navigate(firstId && can('update-orders') ? `/order/${firstId}/sourcing?created=1` : '/order?status=pending');
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (error.payload?.errors) {
                scrollToFirstError();
            } else {
                const message = error.message || 'Failed to create order.';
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
                backTo="/order"
                backLabel="Back to Orders"
                eyebrow="New Order"
                title="Create Order"
                description="Enter the order details, each style with its composition, and the costing information."
            />

            {(lookups.error || requestError) && <InlineAlert tone="red">{lookups.error || requestError}</InlineAlert>}

            {lookups.isLoading ? (
                <LoadingState label="Loading buying offices and customers..." />
            ) : (
                <AddForm
                    form={form}
                    errors={errors}
                    buyingOffices={lookups.buyingOffices}
                    customers={lookups.customers}
                    onCreateBuyingOffice={lookups.addBuyingOffice}
                    onCreateCustomer={lookups.addCustomer}
                    onChange={handleChange}
                    lineHandlers={lineHandlers}
                    onSubmit={handleSubmit}
                    onReset={handleReset}
                    onCancel={() => navigate('/order')}
                    isSubmitting={isSubmitting}
                />
            )}
        </div>
    );
}
