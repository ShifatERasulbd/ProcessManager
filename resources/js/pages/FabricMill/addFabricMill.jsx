import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import FabricMillForm from '@/components/fabricMill/form';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createFabricMill } from './api';
import { EMPTY_FABRIC_MILL, trimFabricMillForm, validateFabricMill } from './validation';

export default function AddFabricMill() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState(EMPTY_FABRIC_MILL);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Fabric Mill');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const fields = trimFabricMillForm(form);
        const clientErrors = validateFabricMill(fields);
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await createFabricMill(fields);

            toast.success('Fabric mill created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/fabric-mill');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create fabric mill.';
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
                backTo="/fabric-mill"
                backLabel="Back to Fabric Mills"
                eyebrow="Fabric Mill Management"
                title="Add Fabric Mill"
                description="Add a fabric mill for merchandisers to pick as an order's Fabric Mill Name."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <FabricMillForm
                mode="create"
                form={form}
                errors={errors}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/fabric-mill')}
                isSubmitting={isSubmitting}
            />
        </div>
    );
}
