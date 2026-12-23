import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import { EMPTY_CAD_FORM, cadNoticeToast, formToPayload, validateCadForm } from '@/components/cad/cadOptions';
import CadForm from '@/components/cad/form';
import CadSidePanel from '@/components/cad/sidePanel';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { showNoticeToast } from '@/lib/notice-toast';

import { createCadEntry } from './api';
import { useCadOptions } from './useCadOptions';
import { useCadOrderContext } from './useCadOrderContext';
import { signaturePayload, useCadSignature } from './useCadSignature';

/** A new CAD entry. "?order=ID" (from an order's details page) picks that order. */
export default function AddCadEntry() {
    const navigate = useNavigate();
    const [searchParams] = useSearchParams();
    const { setPageTitle } = useAppContext();
    const { orders, mySignatureUrl, isLoading, error: loadError } = useCadOptions();

    const [form, setForm] = useState(() => ({ ...EMPTY_CAD_FORM, order_id: searchParams.get('order') || '' }));
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');
    const cadSignature = useCadSignature(mySignatureUrl, setErrors);

    // Beside the form: the picked order, once it is one of those that can be picked
    // (an order from the link that cannot is not loaded).
    const isPickable = !isLoading && orders.some((order) => String(order.id) === String(form.order_id));
    const orderContext = useCadOrderContext(isPickable ? form.order_id : '');

    useEffect(() => {
        setPageTitle('Add CAD Entry');
    }, [setPageTitle]);

    // An order from the link that cannot take an entry (it has one, or is gone) is not picked.
    useEffect(() => {
        if (!isLoading && form.order_id && !orders.some((order) => String(order.id) === String(form.order_id))) {
            setForm((previous) => ({ ...previous, order_id: '' }));
        }
    }, [isLoading, orders, form.order_id]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const clientErrors = validateCadForm(form);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const created = await createCadEntry({ ...formToPayload(form), ...signaturePayload(cadSignature.signature) });

            // A new entry is emailed to the order's merchant and IE.
            showNoticeToast(cadNoticeToast(created?.notifications));
            navigate('/cad');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create the CAD entry.';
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
                    backTo="/cad"
                    backLabel="Back to CAD"
                    eyebrow="Technical"
                    title="Add CAD Entry"
                    description="Give the fabric consumption per piece of an order. No need to wait for IE."
                />

                {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

                {isLoading ? (
                    <LoadingState label="Loading orders..." />
                ) : (
                    !loadError && (
                        <CadForm
                            mode="create"
                            form={form}
                            errors={errors}
                            orders={orders}
                            onChange={handleChange}
                            onSubmit={handleSubmit}
                            onCancel={() => navigate('/cad')}
                            isSubmitting={isSubmitting}
                            signature={cadSignature.signature}
                            mySignatureUrl={cadSignature.mySignatureUrl}
                            isSavingSignature={cadSignature.isSavingSignature}
                            onUseMySignature={cadSignature.signWithMine}
                            onSaveMySignature={cadSignature.saveMine}
                            onRemoveSignature={cadSignature.remove}
                        />
                    )
                )}
            </div>

            {!isLoading && !loadError && (
                <aside aria-label="Previous data of this order">
                    <CadSidePanel orderId={isPickable ? form.order_id : ''} {...orderContext} />
                </aside>
            )}
        </div>
    );
}
