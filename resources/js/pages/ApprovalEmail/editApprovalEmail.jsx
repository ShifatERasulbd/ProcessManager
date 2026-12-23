import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import ApprovalEmailForm from '@/components/approvalEmail/approvalEmailForm';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchApprovalEmail, updateApprovalEmail } from './api';
import { useSuperiors } from './useSuperiors';
import { emailError } from './validation';

export default function EditApprovalEmail() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();
    const { superiors, isLoading: superiorsLoading, error: superiorsError } = useSuperiors();

    const [approvalEmail, setApprovalEmail] = useState(null);
    const [form, setForm] = useState({ email: '' });
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Approval Email');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadApprovalEmail() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchApprovalEmail(id);
                if (!ignore) {
                    setApprovalEmail(data);
                    setForm({ email: data.email });
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This approval email does not exist or was deleted.'
                            : error.message || 'Failed to load approval email.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadApprovalEmail();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const isDirty = approvalEmail !== null && form.email !== approvalEmail.email;

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (approvalEmail) {
            setForm({ email: approvalEmail.email });
        }
        setErrors({});
        setRequestError('');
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
            await updateApprovalEmail(id, email);

            toast.success('Approval email updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/approval-email');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update approval email.';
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
                title="Edit Approval Email"
                description={approvalEmail ? approvalEmail.email : 'Change an email address that receives approval requests.'}
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading approval email..." />
            ) : (
                approvalEmail && (
                    <ApprovalEmailForm
                        mode="edit"
                        approvalEmail={approvalEmail}
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/approval-email')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                        superiors={superiors}
                        superiorsLoading={superiorsLoading}
                        superiorsError={superiorsError}
                    />
                )
            )}
        </div>
    );
}
