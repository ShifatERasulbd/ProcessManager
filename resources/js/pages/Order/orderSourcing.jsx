import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { orderStatus } from '@/components/order/orderOptions';
import SourcingForm from '@/components/order/sourcingForm';
import { sourcingForm, toSourcingPayload, validateSourcing } from '@/components/order/sourcingOptions';
import { useAppContext } from '@/context/AppContext';
import { scrollToFirstError } from '@/lib/form-errors';
import { noticeToast, showNoticeToast } from '@/lib/notice-toast';
import { createFabricMill } from '@/pages/FabricMill/api';
import { createSupplier } from '@/pages/Supplier/api';

import { fetchOrderStyles, fetchSourcingOptions, updateOrderSourcing } from './api';

const byName = (a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' });

/**
 * The fabric mill, down and zipper suppliers, their prices and the
 * submitted FOB price for every style of an order (the green and yellow
 * columns of the costing sheet). The
 * merchandiser comes here right after creating the order (?created=1),
 * and from the order's menu or details page any time after.
 */
export default function OrderSourcing() {
    const { id } = useParams();
    const [searchParams] = useSearchParams();
    const isNew = searchParams.get('created') === '1';
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();

    const [styles, setStyles] = useState([]);
    const [options, setOptions] = useState(null);
    const [form, setForm] = useState(null);
    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Order Sourcing');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const [styleList, optionLists] = await Promise.all([fetchOrderStyles(id), fetchSourcingOptions()]);
                if (!ignore) {
                    setStyles(styleList);
                    setOptions(optionLists);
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

    const savedForm = useMemo(() => Object.fromEntries(styles.map((style) => [style.id, sourcingForm(style)])), [styles]);

    useEffect(() => {
        setForm(savedForm);
    }, [savedForm]);

    const order = styles.find((style) => String(style.id) === String(id)) ?? styles[0] ?? null;
    // Back to the tab the order is listed under.
    const listPath = order ? `/order?status=${orderStatus(order)}` : '/order';
    const isDirty = form !== null && JSON.stringify(form) !== JSON.stringify(savedForm);

    const handleChange = (styleId, field, value) => {
        const index = styles.findIndex((style) => style.id === styleId);
        setForm((previous) => ({ ...previous, [styleId]: { ...previous[styleId], [field]: value } }));
        setErrors((previous) => {
            const next = { ...previous };
            delete next[`styles.${index}.${field}`];
            return next;
        });
    };

    // Adds the new name to its list (kept in name order) and returns it, for the select to pick.
    const addTo = (key, label) => (record) => {
        setOptions((previous) => ({
            ...previous,
            [key]: [...previous[key].filter((item) => item.id !== record.id), { id: record.id, name: record.name }].sort(byName),
        }));
        toast.success(`${label} "${record.name}" added.`, { style: { color: '#16a34a' } });
        return record;
    };

    const onCreate = {
        fabric: can('create-fabric-mills') ? async (name) => addTo('fabric_mills', 'Fabric mill')(await createFabricMill({ name })) : undefined,
        down: can('create-suppliers')
            ? async (name) => addTo('down_suppliers', 'Supplier')(await createSupplier({ name, supplier_category_id: options?.down_category_id ?? null }))
            : undefined,
        zipper: can('create-suppliers')
            ? async (name) => addTo('zipper_suppliers', 'Supplier')(await createSupplier({ name, supplier_category_id: options?.zipper_category_id ?? null }))
            : undefined,
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const ids = styles.map((style) => style.id);
        const validationErrors = validateSourcing(form, ids);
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
            const saved = await updateOrderSourcing(id, ids.map((styleId) => toSourcingPayload(styleId, form[styleId])));
            // Completing the sourcing is the last step: the approvers are emailed when IE, CAD and sample are done too.
            showNoticeToast(noticeToast('Sourcing saved', saved?.notifications));
            // To the tab it is listed under now: completing the sourcing may have made it pending approval.
            const savedOrder = saved?.styles?.find((style) => String(style.id) === String(id));
            navigate(savedOrder ? `/order?status=${orderStatus(savedOrder)}` : listPath);
        } catch (error) {
            const fieldErrors = error.payload?.errors;
            setErrors(fieldErrors || {});
            if (fieldErrors && !fieldErrors.styles) {
                scrollToFirstError();
            } else {
                const message = fieldErrors?.styles?.[0] || error.message || 'Failed to save the sourcing.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const description = !order
        ? 'The fabric mill, down and zipper suppliers, their prices and the submitted FOB price for each style.'
        : styles.length > 1
            ? `${order.customer?.name} · ${styles.length} styles: ${styles.map((style) => style.style).join(', ')}`
            : `${order.customer?.name} · Style ${order.style} · ${order.item_name}`;

    return (
        <div className="space-y-6">
            <PageHeader backTo={listPath} backLabel="Back to Orders" eyebrow="Order Management" title="Order Sourcing" description={description} />

            {isNew && !loadError && (
                <InlineAlert tone="emerald" title={styles.length > 1 ? `Order created with ${styles.length} styles` : 'Order created'}>
                    Now fill in the fabric mill, down and zipper suppliers, their prices and the submitted FOB price
                    {styles.length > 1 ? ' for each style' : ''}. Enter what you know now; the rest can be added later from the
                    order&apos;s menu under “Sourcing”.
                </InlineAlert>
            )}

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading order..." />
            ) : (
                options &&
                styles.length > 0 &&
                // The form catches up with the loaded styles one render later.
                styles.every((style) => form?.[style.id]) && (
                    <SourcingForm
                        styles={styles}
                        form={form}
                        options={options}
                        errors={errors}
                        onChange={handleChange}
                        onCreate={onCreate}
                        onSubmit={handleSubmit}
                        onDiscard={() => {
                            setForm(savedForm);
                            setErrors({});
                            setRequestError('');
                        }}
                        onCancel={() => navigate(listPath)}
                        isDirty={isDirty}
                        isNew={isNew}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
