import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { STANDARD_DAYS, deadlineToForm, formToPayload, orderLabel, validateDeadlineForm } from '@/components/deadline/deadlineOptions';
import DeadlineForm from '@/components/deadline/form';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchDeadline, updateDeadline } from './api';

const LIST_PATH = '/deadline';

/** Changes an order's deadlines; `id` is the order's. */
export default function EditDeadline() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [order, setOrder] = useState(null);
    const [standard, setStandard] = useState(STANDARD_DAYS);
    const [form, setForm] = useState(() => deadlineToForm(null));
    const [errors, setErrors] = useState({});
    const [isLoading, setIsLoading] = useState(true);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Deadline');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchDeadline(id);
                if (!ignore) {
                    setOrder(data.order);
                    setStandard(data.standard ?? STANDARD_DAYS);
                    setForm(deadlineToForm(data.order));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.status === 404 ? 'This order does not exist or was deleted.' : error.message || 'Failed to load the deadline.');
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

    const savedForm = useMemo(() => (order ? deadlineToForm(order) : null), [order]);
    const isDirty = savedForm !== null && JSON.stringify(savedForm) !== JSON.stringify(form);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => {
            const next = withoutError(previous, name);
            // The CAD deadline also answers "enter at least one", which is shown on the IE one.
            return name === 'cad_days' ? withoutError(next, 'ie_days') : next;
        });
    };

    const handleDiscard = () => {
        if (savedForm) {
            setForm(savedForm);
        }
        setErrors({});
        setRequestError('');
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateDeadlineForm(form);
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const saved = await updateDeadline(id, formToPayload(form));
            toast.success(`Deadline of style ${saved.order.style} saved.`, { style: { color: '#16a34a' } });
            navigate(LIST_PATH);
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update the deadline.';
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
                backTo={LIST_PATH}
                backLabel="Back to Deadlines"
                eyebrow="Technical"
                title="Edit Deadline"
                description={order ? orderLabel(order) : "Change how many days IE and CAD have for an order."}
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading the deadline..." />
            ) : (
                order && (
                    <DeadlineForm
                        form={form}
                        order={order}
                        standard={standard}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate(LIST_PATH)}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                        submitLabel="Update Deadline"
                        submittingLabel="Updating..."
                        note="Leave a deadline blank for the standard days. Delete the deadline from the list to use the standard days for both."
                    />
                )
            )}
        </div>
    );
}
