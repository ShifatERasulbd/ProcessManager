import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import CostingForm from '@/components/order/costingForm';
import { costingForm, costingValues, newOtherCost, toCostingPayload, validateCosting } from '@/components/order/costingOptions';
import { orderStatus } from '@/components/order/orderOptions';
import { useAppContext } from '@/context/AppContext';
import { scrollToFirstError } from '@/lib/form-errors';

import { fetchOrder, updateOrderCosting } from './api';

/** Without the errors of the other costs: their rows' numbers change when one is removed. */
function withoutOtherCostErrors(errors) {
    return Object.fromEntries(Object.entries(errors).filter(([key]) => !key.startsWith('other_costs')));
}

/**
 * The order's costing: the freight and duty costs and any other costs, in US
 * dollars. The merchandiser comes here from the order's menu or its details
 * page.
 */
export default function OrderCosting() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [order, setOrder] = useState(null);
    const [form, setForm] = useState(() => costingForm(null));
    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Order Costing');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchOrder(id);
                if (!ignore) {
                    setOrder(data);
                    setForm(costingForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.status === 404 ? 'This order does not exist or was deleted.' : error.message || 'Failed to load the order.');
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
    }, [id]);

    const savedValues = useMemo(() => costingValues(costingForm(order)), [order]);
    const isDirty = order !== null && costingValues(form) !== savedValues;
    // Back to the tab the order is listed under.
    const listPath = order ? `/order?status=${orderStatus(order)}` : '/order';

    const handleChange = (field, value) => {
        setForm((previous) => ({ ...previous, [field]: value }));
        setErrors((previous) => {
            const next = { ...previous };
            delete next[field];
            return next;
        });
    };

    const handleOtherCostChange = (index, field, value) => {
        setForm((previous) => ({
            ...previous,
            other_costs: previous.other_costs.map((cost, position) => (position === index ? { ...cost, [field]: value } : cost)),
        }));
        setErrors((previous) => {
            const next = { ...previous };
            delete next[`other_costs.${index}.${field}`];
            return next;
        });
    };

    const handleAddOtherCost = () => {
        setForm((previous) => ({ ...previous, other_costs: [...previous.other_costs, newOtherCost()] }));
    };

    const handleRemoveOtherCost = (index) => {
        setForm((previous) => ({ ...previous, other_costs: previous.other_costs.filter((_, position) => position !== index) }));
        setErrors(withoutOtherCostErrors);
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateCosting(form);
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
            await updateOrderCosting(id, toCostingPayload(form));
            toast.success('Costing saved.', { style: { color: '#16a34a' } });
            navigate(listPath);
        } catch (error) {
            const fieldErrors = error.payload?.errors;
            if (fieldErrors) {
                setErrors(fieldErrors);
                scrollToFirstError();
            } else {
                const message = error.message || 'Failed to save the costing.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const description = order
        ? [order.buying_office?.name, order.customer?.name, `Style ${order.style}`, order.item_name].filter(Boolean).join(' · ')
        : 'The freight, duty and other costs of the order.';

    return (
        <div className="space-y-6">
            <PageHeader backTo={listPath} backLabel="Back to Orders" eyebrow="Order Management" title="Order Costing" description={description} />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading order..." />
            ) : (
                order && (
                    <CostingForm
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onOtherCostChange={handleOtherCostChange}
                        onAddOtherCost={handleAddOtherCost}
                        onRemoveOtherCost={handleRemoveOtherCost}
                        onSubmit={handleSubmit}
                        onDiscard={() => {
                            setForm(costingForm(order));
                            setErrors({});
                            setRequestError('');
                        }}
                        onCancel={() => navigate(listPath)}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
