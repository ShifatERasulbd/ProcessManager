import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import ApprovalEmailForm from '@/components/approvalEmail/approvalEmailForm';
import { InlineAlert, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { createApprovalEmail } from './api';
import { useSuperiors } from './useSuperiors';
import { emailError } from './validation';

export default function AddApprovalEmail() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();
    const { superiors, isLoading: superiorsLoading, error: superiorsError } = useSuperiors();

    const [form, setForm] = useState({ email: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Add Approval Email');
    }, [setPageTitle]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const email = form.email.trim().toLowerCase();
        const error = emailError(email);
        if (error) {
            setErrors({ email: [error] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            await createApprovalEmail(email);

            toast.success('Approval email added successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/approval-email');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to add approval email.';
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
                backTo="/approval-email"
                backLabel="Back to Approval Emails"
                eyebrow="Approval"
                title="Add Approval Email"
                description="Add an email address that should receive approval requests."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <ApprovalEmailForm
                mode="create"
                form={form}
                errors={errors}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/approval-email')}
                isSubmitting={isSubmitting}
                superiors={superiors}
                superiorsLoading={superiorsLoading}
                superiorsError={superiorsError}
            />
        </div>
    );
}
