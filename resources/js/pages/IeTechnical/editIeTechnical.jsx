import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import IeTechnicalForm from '@/components/ieTechnical/form';
import OrderSidePanel from '@/components/order/orderSidePanel';
import {
    DEFAULT_DEADLINE_DAYS,
    IE_HISTORY_FIELDS,
    emptyIeForm,
    formToPayload,
    recordToForm,
    validateIeForm,
} from '@/components/ieTechnical/ieTechnicalOptions';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { noticeToast, showNoticeToast } from '@/lib/notice-toast';

import { saveMySignature } from '@/pages/User/api';

import { fetchIeTechnical, saveIeTechnical } from './api';

const LIST_PATH = '/ie-technical';

// No change to the saved signature. `useMine`: sign with the signature saved on the user's account.
const SIGNATURE_UNCHANGED = { useMine: false, remove: false };

/** Enter or update one order's IE Technical procedure. */
export default function EditIeTechnical() {
    const { orderId } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [order, setOrder] = useState(null);
    // Beside the form: the order as entered, and what was saved before.
    const [orderDetails, setOrderDetails] = useState(null);
    const [history, setHistory] = useState([]);
    const [defaultDays, setDefaultDays] = useState(DEFAULT_DEADLINE_DAYS);
    const [form, setForm] = useState(emptyIeForm);
    const [signature, setSignature] = useState(SIGNATURE_UNCHANGED);
    const [mySignatureUrl, setMySignatureUrl] = useState(null);
    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isSavingSignature, setIsSavingSignature] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('IE Technical');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchIeTechnical(orderId);
                if (!ignore) {
                    const days = data.default_deadline_days ?? DEFAULT_DEADLINE_DAYS;
                    setOrder(data.order);
                    setOrderDetails(data.order_details ?? null);
                    setHistory(Array.isArray(data.history) ? data.history : []);
                    setDefaultDays(days);
                    setForm(recordToForm(data.order.ie_technical, days));
                    setMySignatureUrl(data.my_signature_url || null);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404 ? 'This order does not exist or was deleted.' : error.message || 'Failed to load the order.',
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
    }, [orderId]);

    const record = order?.ie_technical ?? null;
    const savedForm = useMemo(() => recordToForm(record, defaultDays), [record, defaultDays]);
    const signatureChanged = signature.useMine || (signature.remove && Boolean(record?.signature_url));
    const isDirty = JSON.stringify(savedForm) !== JSON.stringify(form) || signatureChanged;

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    // Signing is authorizing.
    const sign = (next) => {
        setSignature(next);
        setErrors((previous) => withoutError(previous, 'signature'));
        if (!form.authorized) {
            handleChange('authorized', true);
        }
    };

    const handleUseMySignature = () => sign({ ...SIGNATURE_UNCHANGED, useMine: true });

    // Drawn or uploaded once: saved to the user's account, and used for this authorization.
    const handleSaveMySignature = async (file) => {
        setIsSavingSignature(true);
        setErrors((previous) => withoutError(previous, 'signature'));

        try {
            const { signature_url: url } = await saveMySignature(file);
            setMySignatureUrl(url);
            handleUseMySignature();
            toast.success('Signature saved to your account. From now on, sign with Use My Signature.', { style: { color: '#16a34a' } });
        } catch (error) {
            const message = error.payload?.errors?.signature?.[0] || error.message || 'Could not save your signature.';
            setErrors((previous) => ({ ...previous, signature: [message] }));
        } finally {
            setIsSavingSignature(false);
        }
    };

    // The signature is the authorization: removing it takes the authorization off when saved.
    const handleRemoveSignature = () => {
        setSignature({ ...SIGNATURE_UNCHANGED, remove: true });
        setErrors((previous) => withoutError(withoutError(previous, 'signature'), 'authorized'));
        if (form.authorized) {
            handleChange('authorized', false);
        }
    };

    const handleDiscard = () => {
        setForm(savedForm);
        setSignature(SIGNATURE_UNCHANGED);
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateIeForm(form);
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            setRequestError('');
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const result = await saveIeTechnical(orderId, formToPayload(form), {
                useMySignature: signature.useMine,
                removeSignature: signature.remove,
            });

            // Authorizing the report emails the person who created the order and, when CAD and the
            // sample are done too (IE finished last), the approvers.
            const creator = result?.notification;
            showNoticeToast(
                noticeToast('IE Technical saved', [
                    ...(creator ? [{ to: creator.to, roles: ['merchant'], sent: creator.sent }] : []),
                    ...(result?.notifications ?? []),
                ]),
            );
            navigate(LIST_PATH);
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to save.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const description = order
        ? [
            order.buying_office?.name,
            order.customer?.name,
            `Style ${order.style}`,
            order.item_name,
            `${Number(order.order_qty).toLocaleString()} pcs`,
        ].filter(Boolean).join(' · ')
        : 'SMV & CM from IE, and their authorization by IE & Technical.';

    return (
        <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start">
            <div className="min-w-0 space-y-6">
                <PageHeader
                    backTo={LIST_PATH}
                    backLabel="Back to IE Technical"
                    eyebrow="IE Technical"
                    title="Update IE Technical"
                    description={description}
                />

                {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

                {isLoading ? (
                    <LoadingState label="Loading order..." />
                ) : (
                    order && (
                        <IeTechnicalForm
                            form={form}
                            record={record}
                            defaultDays={defaultDays}
                            signature={signature}
                            mySignatureUrl={mySignatureUrl}
                            onUseMySignature={handleUseMySignature}
                            onSaveMySignature={handleSaveMySignature}
                            onRemoveSignature={handleRemoveSignature}
                            errors={errors}
                            onChange={handleChange}
                            onSubmit={handleSubmit}
                            onDiscard={handleDiscard}
                            onCancel={() => navigate(LIST_PATH)}
                            isDirty={isDirty}
                            isSubmitting={isSubmitting}
                            isSavingSignature={isSavingSignature}
                        />
                    )
                )}
            </div>

            {!isLoading && order && (
                <aside aria-label="Previous data of this order">
                    <OrderSidePanel department="ie" details={orderDetails} history={history} fields={IE_HISTORY_FIELDS} />
                </aside>
            )}
        </div>
    );
}
