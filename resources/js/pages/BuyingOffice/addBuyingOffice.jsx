import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import BuyingOfficeForm from '@/components/buyingOffice/buyingOfficeForm';
import { EMPTY_BUYING_OFFICE, trimBuyingOfficeForm, validateBuyingOffice } from '@/components/buyingOffice/buyingOfficeOptions';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createBuyingOffice } from './api';

export default function AddBuyingOffice() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState(EMPTY_BUYING_OFFICE);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Buying Office');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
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
            const { record, created } = await createBuyingOffice(fields);

            if (!created) {
                setErrors({ name: [`"${record.name}" is already in the buying office list.`] });
                return;
            }

            toast.success('Buying office created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/buying-office');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create buying office.';
                setRequestError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="space-y-6">
            <PageHeader
                backTo="/buying-office"
                backLabel="Back to Buying Offices"
                eyebrow="Buying Office Management"
                title="Add Buying Office"
                description="Add a buying office, with its address and contact person, so it can be picked on orders."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <BuyingOfficeForm
                form={form}
                errors={errors}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/buying-office')}
                isSubmitting={isSubmitting}
                submitLabel="Create Buying Office"
                submittingLabel="Creating..."
            />
        </div>
    );
}
