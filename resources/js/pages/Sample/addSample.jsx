import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import SampleForm from '@/components/sample/form';
import SampleSidePanel from '@/components/sample/sidePanel';
import { todayIso } from '@/components/ieTechnical/ieTechnicalOptions';
import { EMPTY_SAMPLE_FORM, formToPayload, validateSampleForm } from '@/components/sample/sampleOptions';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { noticeToast, showNoticeToast } from '@/lib/notice-toast';

import { createSample } from './api';
import { useSampleOrderContext } from './useSampleOrderContext';
import { useSampleOrders } from './useSampleOrders';

/** A new sample entry. "?order=ID" (from an order's details page) picks that order. */
export default function AddSample() {
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const { setPageTitle } = useAppContext();
    const { orders, isLoading, error: loadError } = useSampleOrders();

    const [form, setForm] = useState(() => ({ ...EMPTY_SAMPLE_FORM, submission_date: todayIso(), order_id: searchParams.get('order') || '' }));
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    // Beside the form: the picked order, once it is one of those that can be picked
    // (an order from the link that cannot is not loaded).
    const isPickable = !isLoading && orders.some((order) => String(order.id) === String(form.order_id));
    const orderContext = useSampleOrderContext(isPickable ? form.order_id : '');

    useEffect(() => {
        setPageTitle('Add Sample Entry');
    }, [setPageTitle]);

    // An order from the link that cannot take an entry (it has one, or is gone) is not picked.
    useEffect(() => {
        if (!isLoading && form.order_id && !orders.some((order) => String(order.id) === String(form.order_id))) {
            setForm((previous) => ({ ...previous, order_id: '' }));
        }
    }, [isLoading, orders, form.order_id]);

    // The pieces the merchandiser asked for on the picked order fill the field in; they can still be changed.
    useEffect(() => {
        const picked = orders.find((order) => String(order.id) === String(form.order_id));
        if (picked?.dev_sample_qty) {
            setForm((previous) => ({ ...previous, dev_sample_qty: String(picked.dev_sample_qty) }));
        }
    }, [orders, form.order_id]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const clientErrors = validateSampleForm(form);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const created = await createSample(formToPayload(form));

            showNoticeToast(noticeToast('Sample submitted', created?.notifications));
            navigate('/sample');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create the sample entry.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
            <div className="min-w-0 space-y-6">
                <PageHeader
                    backTo="/sample"
                    backLabel="Back to Samples"
                    eyebrow="Sampling"
                    title="Add Sample Entry"
                    description="Give how many pieces the order's dev sample needs and submit it. The merchandiser who created the order is emailed."
                />

                {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

                {isLoading ? (
                    <LoadingState label="Loading orders..." />
                ) : (
                    !loadError && (
                        <SampleForm
                            mode="create"
                            form={form}
                            errors={errors}
                            orders={orders}
                            onChange={handleChange}
                            onSubmit={handleSubmit}
                            onCancel={() => navigate('/sample')}
                            isSubmitting={isSubmitting}
                        />
                    )
                )}
            </div>

            {!isLoading && !loadError && (
                <aside aria-label="Previous data of this order">
                    <SampleSidePanel orderId={isPickable ? form.order_id : ''} {...orderContext} />
                </aside>
            )}
        </div>
    );
}
