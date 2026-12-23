import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { CAD_FIELDS, EMPTY_CAD_FORM, entryToForm, formToPayload, validateCadForm } from '@/components/cad/cadOptions';
import { orderLabel } from '@/components/order/orderOptions';
import CadForm from '@/components/cad/form';
import CadSidePanel from '@/components/cad/sidePanel';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { noticeToast, showNoticeToast } from '@/lib/notice-toast';

import { fetchCadEntry, updateCadEntry } from './api';
import { useCadOptions } from './useCadOptions';
import { useCadOrderContext } from './useCadOrderContext';
import { signaturePayload, useCadSignature } from './useCadSignature';

export default function EditCadEntry() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();
    const options = useCadOptions(id);

    const [entry, setEntry] = useState(null);
    const [form, setForm] = useState(EMPTY_CAD_FORM);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');
    const cadSignature = useCadSignature(options.mySignatureUrl, setErrors);

    useEffect(() => {
        setPageTitle('Edit CAD Entry');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchCadEntry(id);
                if (!ignore) {
                    setEntry(data);
                    setForm(entryToForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This CAD entry does not exist, or its order was deleted.'
                            : error.message || 'Failed to load the CAD entry.',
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

    // "Update" and "Discard" only enable after a change, the signature's included.
    const saved = entryToForm(entry);
    const signatureChanged = cadSignature.signature.useMine || (cadSignature.signature.remove && Boolean(entry?.signature_url));
    const isDirty =
        entry !== null && (signatureChanged || CAD_FIELDS.some((field) => String(form[field] ?? '') !== String(saved[field] ?? '')));

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (entry) {
            setForm(entryToForm(entry));
        }
        cadSignature.reset();
        setErrors({});
        setRequestError('');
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
            const saved = await updateCadEntry(id, { ...formToPayload(form), ...signaturePayload(cadSignature.signature) });

            // When this save finishes the order (IE and the sample done too), the approvers are emailed.
            showNoticeToast(noticeToast('CAD entry updated', saved?.notifications));
            navigate('/cad');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update the CAD entry.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const error = loadError || options.error || requestError;
    const isReady = !isLoading && !options.isLoading && entry !== null && !options.error;
    // Beside the form: the order it is tagged to, or the one picked instead.
    const orderContext = useCadOrderContext(isReady ? form.order_id : '');

    return (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
            <div className="min-w-0 space-y-6">
                <PageHeader
                    backTo="/cad"
                    backLabel="Back to CAD"
                    eyebrow="Technical"
                    title="Edit CAD Entry"
                    description={entry ? orderLabel(entry.order) : 'Change a CAD entry or the order it is tagged to.'}
                />

                {error && <InlineAlert tone="red">{error}</InlineAlert>}

                {isLoading || options.isLoading ? (
                    <LoadingState label="Loading CAD entry..." />
                ) : (
                    entry &&
                    !options.error && (
                        <CadForm
                            mode="edit"
                            entry={entry}
                            form={form}
                            errors={errors}
                            orders={options.orders}
                            onChange={handleChange}
                            onSubmit={handleSubmit}
                            onCancel={() => navigate('/cad')}
                            onDiscard={handleDiscard}
                            isDirty={isDirty}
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

            {isReady && (
                <aside aria-label="Previous data of this order">
                    <CadSidePanel orderId={form.order_id} {...orderContext} />
                </aside>
            )}
        </div>
    );
}
