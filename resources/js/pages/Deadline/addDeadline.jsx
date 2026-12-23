import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import { STANDARD_DAYS, deadlineToForm, formToPayload, hasOwnDeadline, validateDeadlineForm } from '@/components/deadline/deadlineOptions';
import DeadlineForm from '@/components/deadline/form';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createDeadline, fetchDeadlines } from './api';

const LIST_PATH = '/deadline';

/** Gives an order with the standard days a deadline of its own; ?order=ID picks the order. */
export default function AddDeadline() {
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const { setPageTitle } = useAppContext();

    const [orders, setOrders] = useState([]);
    const [standard, setStandard] = useState(STANDARD_DAYS);
    const [form, setForm] = useState(() => deadlineToForm(null));
    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Deadline');
    }, [setPageTitle]);

    // The orders that have the standard days.
    useEffect(() => {
        let ignore = false;

        fetchDeadlines()
            .then((data) => {
                if (ignore) return;
                const open = data.orders.filter((order) => !hasOwnDeadline(order));
                const wanted = open.find((order) => String(order.id) === searchParams.get('order'));

                setOrders(open);
                setStandard(data.standard ?? STANDARD_DAYS);
                if (wanted) {
                    setForm((previous) => ({ ...previous, order_id: String(wanted.id) }));
                }
            })
            .catch((error) => !ignore && setRequestError(error.message || 'Failed to load the orders.'))
            .finally(() => !ignore && setIsLoading(false));

        return () => {
            ignore = true;
        };
    }, [searchParams]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => {
            const next = withoutError(previous, name);
            // The CAD deadline also answers "enter at least one", which is shown on the IE one.
            return name === 'cad_days' ? withoutError(next, 'ie_days') : next;
        });
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateDeadlineForm(form, { needsOrder: true });
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const { order } = await createDeadline(formToPayload(form, { withOrder: true }));
            toast.success(`Style ${order.style} now has its own deadline.`, { style: { color: '#16a34a' } });
            navigate(LIST_PATH);
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to add the deadline.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const selected = orders.find((order) => String(order.id) === form.order_id) ?? null;
    const noneLeft = !isLoading && !requestError && orders.length === 0;

    return (
        <div className="space-y-6">
            <PageHeader
                backTo={LIST_PATH}
                backLabel="Back to Deadlines"
                eyebrow="Technical"
                title="Add Deadline"
                description="Give an order its own IE and CAD deadline instead of the standard days."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}
            {noneLeft && <InlineAlert tone="amber">Every order has its own deadline already. Edit one from the list instead.</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading orders..." />
            ) : (
                orders.length > 0 && (
                    <DeadlineForm
                        form={form}
                        order={selected}
                        orderOptions={orders}
                        standard={standard}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate(LIST_PATH)}
                        isSubmitting={isSubmitting}
                        submitLabel="Add Deadline"
                        submittingLabel="Adding..."
                    />
                )
            )}
        </div>
    );
}
