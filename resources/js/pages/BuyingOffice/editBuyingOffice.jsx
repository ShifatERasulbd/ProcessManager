import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import BuyingOfficeForm from '@/components/buyingOffice/buyingOfficeForm';
import {
    BUYING_OFFICE_FIELDS,
    EMPTY_BUYING_OFFICE,
    toBuyingOfficeForm,
    trimBuyingOfficeForm,
    validateBuyingOffice,
} from '@/components/buyingOffice/buyingOfficeOptions';
import { formatAddedOn } from '@/components/buyingOffice/table';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchBuyingOffice, updateBuyingOffice } from './api';

export default function EditBuyingOffice() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [buyingOffice, setBuyingOffice] = useState(null);
    const [form, setForm] = useState(EMPTY_BUYING_OFFICE);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Buying Office');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadBuyingOffice() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchBuyingOffice(id);
                if (!ignore) {
                    setBuyingOffice(data);
                    setForm(toBuyingOfficeForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This buying office does not exist or was deleted.'
                            : error.message || 'Failed to load buying office.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadBuyingOffice();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const saved = toBuyingOfficeForm(buyingOffice);
    const isDirty = buyingOffice !== null && BUYING_OFFICE_FIELDS.some((field) => form[field] !== saved[field]);
    const ordersCount = buyingOffice?.orders_count ?? 0;

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (buyingOffice) {
            setForm(toBuyingOfficeForm(buyingOffice));
        }
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const fields = trimBuyingOfficeForm(form);
        const clientErrors = validateBuyingOffice(fields);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await updateBuyingOffice(id, fields);

            toast.success('Buying office updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/buying-office');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update buying office.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    const note = buyingOffice
        ? `Added${buyingOffice.creator?.name ? ` by ${buyingOffice.creator.name}` : ''} on ${formatAddedOn(buyingOffice.created_at)}`
        : '';

    return (
        <div className="space-y-6">
            <PageHeader
                backTo="/buying-office"
                backLabel="Back to Buying Offices"
                eyebrow="Buying Office Management"
                title="Edit Buying Office"
                description={
                    buyingOffice
                        ? `${buyingOffice.name} · used on ${ordersCount === 1 ? '1 order' : `${ordersCount} orders`}`
                        : 'Change the name, address or contact person of a buying office.'
                }
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading buying office..." />
            ) : (
                buyingOffice && (
                    <BuyingOfficeForm
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/buying-office')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                        submitLabel="Update Buying Office"
                        submittingLabel="Updating..."
                        hint={
                            ordersCount > 0
                                ? `Renaming also changes the name shown on the ${ordersCount === 1 ? 'order' : `${ordersCount} orders`} that use it.`
                                : undefined
                        }
                        note={note}
                    />
                )
            )}
        </div>
    );
}
