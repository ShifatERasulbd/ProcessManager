import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import EditForm from '@/components/order/editForm';
import { orderStatus, savedOrderForm, validateEditedOrder } from '@/components/order/orderOptions';
import { useAppContext } from '@/context/AppContext';
import { scrollToFirstError, withoutError } from '@/lib/form-errors';

import { fetchOrderStyles, toEditedOrderFormData, updateOrderStyles } from './api';
import { useOrderLookups } from './useOrderLookups';
import { useStyleLines } from './useStyleLines';

/**
 * The server numbers the styles it was sent (styles.N...), which leaves out
 * those marked for deletion; this puts its errors back on the lines of the
 * form. An error about remove_ids is shown under the styles.
 */
function toFormErrors(errors, lines) {
    const formIndexes = lines.flatMap((line, index) => (line.removed ? [] : [index]));

    return Object.fromEntries(
        Object.entries(errors).map(([key, messages]) => {
            const match = key.match(/^styles\.(\d+)\.(.+)$/);
            if (match) {
                return [`styles.${formIndexes[Number(match[1])] ?? match[1]}.${match[2]}`, messages];
            }

            return [key === 'remove_ids' || key.startsWith('remove_ids.') ? 'styles' : key, messages];
        }),
    );
}

const plural = (count, noun) => `${count} ${noun}${count === 1 ? '' : 's'}`;

export default function EditOrder() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const lookups = useOrderLookups();

    const [styles, setStyles] = useState([]);
    const [form, setForm] = useState(null);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');
    const lineHandlers = useStyleLines(setForm, setErrors);

    useEffect(() => {
        setPageTitle('Edit Order');
    }, [setPageTitle]);

    // The style opened, whose shared fields the form starts from.
    const order = useMemo(() => styles.find((style) => String(style.id) === String(id)) ?? styles[0] ?? null, [styles, id]);
    const savedStyles = useMemo(() => Object.fromEntries(styles.map((style) => [style.id, style])), [styles]);
    // Compared with the form so "Update" and "Discard" only enable after a change.
    const savedForm = useMemo(() => (order ? savedOrderForm(order, styles) : null), [order, styles]);

    useEffect(() => {
        let ignore = false;

        async function loadStyles() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchOrderStyles(id);
                if (!ignore) {
                    setStyles(data);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.status === 404 ? 'This order does not exist or was deleted.' : error.message || 'Failed to load order.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadStyles();

        return () => {
            ignore = true;
        };
    }, [id]);

    useEffect(() => {
        setForm(savedForm);
    }, [savedForm]);

    // Back to the tab the order is listed under.
    const listPath = order ? `/order?status=${orderStatus(order)}` : '/order';
    const isDirty = savedForm !== null && form !== null && JSON.stringify(savedForm) !== JSON.stringify(form);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        setForm(savedForm);
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateEditedOrder(form);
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
            await updateOrderStyles(id, toEditedOrderFormData(form));

            const added = form.styles.filter((line) => !line.id && !line.removed).length;
            const deleted = form.styles.filter((line) => line.id && line.removed).length;
            const changes = [
                added ? `${plural(added, 'style')} added` : null,
                deleted ? `${plural(deleted, 'style')} deleted` : null,
            ].filter(Boolean);

            toast.success(changes.length ? `Order updated: ${changes.join(', ')}.` : 'Order updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate(listPath);
        } catch (error) {
            const fieldErrors = error.payload?.errors;
            setErrors(fieldErrors ? toFormErrors(fieldErrors, form.styles) : {});
            if (fieldErrors) {
                scrollToFirstError();
            } else {
                const message = error.message || 'Failed to update order.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const description = !order
        ? 'Update the order, its styles and costing information.'
        : styles.length > 1
            ? `${order.customer?.name} · ${styles.length} styles: ${styles.map((style) => style.style).join(', ')}`
            : `${order.customer?.name} · Style ${order.style} · ${order.item_name}`;

    return (
        <div className="space-y-6">
            <PageHeader backTo={listPath} backLabel="Back to Orders" eyebrow="Order Management" title="Edit Order" description={description} />

            {(loadError || lookups.error || requestError) && (
                <InlineAlert tone="red">{loadError || lookups.error || requestError}</InlineAlert>
            )}

            {isLoading || lookups.isLoading ? (
                <LoadingState label="Loading order..." />
            ) : (
                order &&
                form && (
                    <EditForm
                        form={form}
                        order={order}
                        savedStyles={savedStyles}
                        errors={errors}
                        buyingOffices={lookups.buyingOffices}
                        customers={lookups.customers}
                        onCreateBuyingOffice={lookups.addBuyingOffice}
                        onCreateCustomer={lookups.addCustomer}
                        onChange={handleChange}
                        lineHandlers={lineHandlers}
                        canDeleteStyles={can('delete-orders')}
                        onSubmit={handleSubmit}
                        onDiscard={handleDiscard}
                        onCancel={() => navigate(listPath)}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
