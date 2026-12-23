import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import FabricMillForm from '@/components/fabricMill/form';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';

import { fetchFabricMill, updateFabricMill } from './api';
import {
    EMPTY_FABRIC_MILL,
    FABRIC_MILL_FIELDS,
    toFabricMillForm,
    trimFabricMillForm,
    validateFabricMill,
} from './validation';

export default function EditFabricMill() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [mill, setMill] = useState(null);
    const [form, setForm] = useState(EMPTY_FABRIC_MILL);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [requestError, setRequestError] = useState('');

    useEffect(() => {
        setPageTitle('Edit Fabric Mill');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadMill() {
            setIsLoading(true);
            setLoadError('');

            try {
                const data = await fetchFabricMill(id);
                if (!ignore) {
                    setMill(data);
                    setForm(toFabricMillForm(data));
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(
                        error.status === 404
                            ? 'This fabric mill does not exist or was deleted.'
                            : error.message || 'Failed to load fabric mill.',
                    );
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadMill();

        return () => {
            ignore = true;
        };
    }, [id]);

    // "Update" and "Discard" only enable after a change.
    const saved = toFabricMillForm(mill);
    const isDirty = mill !== null && FABRIC_MILL_FIELDS.some((field) => form[field] !== saved[field]);

    const handleChange = (name, value) => {
        setForm((previous) => ({ ...previous, [name]: value }));
        setErrors((previous) => withoutError(previous, name));
    };

    const handleDiscard = () => {
        if (mill) {
            setForm(toFabricMillForm(mill));
        }
        setErrors({});
        setRequestError('');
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
            await updateFabricMill(id, fields);

            toast.success('Fabric mill updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/fabric-mill');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update fabric mill.';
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
                title="Edit Fabric Mill"
                description={mill ? mill.name : 'Change a fabric mill and its contact details.'}
            />

            {(loadError || requestError) && <InlineAlert tone="red">{loadError || requestError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading fabric mill..." />
            ) : (
                mill && (
                    <FabricMillForm
                        mode="edit"
                        mill={mill}
                        form={form}
                        errors={errors}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate('/fabric-mill')}
                        onDiscard={handleDiscard}
                        isDirty={isDirty}
                        isSubmitting={isSubmitting}
                    />
                )
            )}
        </div>
    );
}
