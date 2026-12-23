import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { orderLabel } from '@/components/order/orderOptions';
import SampleForm from '@/components/sample/form';
import SampleSidePanel from '@/components/sample/sidePanel';
import {
    EMPTY_SAMPLE_FORM,
    SAMPLE_FIELDS,
    formToPayload,
    sampleToForm,
    validateSampleForm,
} from '@/components/sample/sampleOptions';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { noticeToast, showNoticeToast } from '@/lib/notice-toast';

import { fetchSample, updateSample } from './api';
import { useSampleOrderContext } from './useSampleOrderContext';

/**
 * A submitted sample's quantity. Only the merchandiser who created its order
 * or a super admin may change it (`can_edit`, which the server enforces);
 * it stays on its order. The merchandiser may not see the sample sheet, so
 * they go back to the order instead.
 */
export default function EditSample() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();

    const [sample, setSample] = useState(null);
    const [form, setForm] = useState(EMPTY_SAMPLE_FORM);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Sample Entry');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchSample(id);
                if (!ignore) {
                    setSample(data);
                    setForm(sampleToForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This sample entry does not exist, or its order was deleted.'
                            : error.status === 403
                              ? 'Only the merchandiser who created the order or a super admin can open this sample.'
                              : error.message || 'Failed to load the sample entry.',
                    );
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

    const backTo = can('read-samples') || !sample?.order ? '/sample' : `/order/${sample.order.id}`;
    const isLocked = sample !== null && !sample.can_edit;

    // "Update" and "Discard" only enable after a change.
    const saved = sampleToForm(sample);
    const isDirty = sample !== null && SAMPLE_FIELDS.some((field) => String(form[field] ?? '') !== String(saved[field] ?? ''));

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (sample) {
            setForm(sampleToForm(sample));
        }
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const clientErrors = validateSampleForm(form, sample?.submission_date || null);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const saved = await updateSample(id, formToPayload(form));

            // When this save submits the sample and IE and CAD are done too, the approvers are emailed.
            showNoticeToast(noticeToast('Sample entry updated', saved?.notifications));
            navigate(backTo);
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update the sample entry.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const error = loadError || requestError;
    const isReady = !isLoading && sample !== null;
    // Beside the form: the order it is tagged to.
    const orderContext = useSampleOrderContext(isReady ? form.order_id : '');

    return (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
            <div className="min-w-0 space-y-6">
                <PageHeader
                    backTo={backTo}
                    backLabel={backTo === '/sample' ? 'Back to Samples' : 'Back to the order'}
                    eyebrow="Sampling"
                    title="Edit Sample Entry"
                    description={sample ? orderLabel(sample.order) : 'Change a submitted sample.'}
                />

                {error && <InlineAlert tone="red">{error}</InlineAlert>}

                {isLocked && (
                    <InlineAlert tone="amber">
                        This sample is submitted. Only the merchandiser who created the order or a super admin can change it.
                    </InlineAlert>
                )}

                {isLoading ? (
                    <LoadingState label="Loading sample entry..." />
                ) : (
                    sample &&
                    !isLocked && (
                        <SampleForm
                            mode="edit"
                            sample={sample}
                            form={form}
                            errors={errors}
                            orders={sample.order ? [sample.order] : []}
                            onChange={handleChange}
                            onSubmit={handleSubmit}
                            onCancel={() => navigate(backTo)}
                            onDiscard={handleDiscard}
                            isDirty={isDirty}
                            isSubmitting={isSubmitting}
                        />
                    )
                )}
            </div>

            {isReady && (
                <aside aria-label="Previous data of this order">
                    <SampleSidePanel orderId={form.order_id} {...orderContext} />
                </aside>
            )}
        </div>
    );
}
