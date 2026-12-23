import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, PageHeader } from '@/components/layout/page';
import UserForm from '@/components/user/userForm';
import RoleAssignment from '@/components/user/roleAssignment';
import { useAppContext } from '@/context/AppContext';
import { firstError, withoutError } from '@/lib/form-errors';
import { fetchRoleOptions } from '@/pages/Role/api';

import { createUser } from './api';

const initialForm = {
    name: '',
    company_name: '',
    phone_number: '',
    avatar: null,
    avatar_preview: '',
    email: '',
    password: '',
    c_password: '',
    role_ids: [],
};

function validateForm(form) {
    const errors = {};

    if (!form.name.trim()) {
        errors.name = ['The user name field is required.'];
    }

    if (!form.email.trim()) {
        errors.email = ['The email field is required.'];
    }

    if (!form.company_name.trim()) {
        errors.company_name = ['The company name field is required.'];
    }

    if (!form.phone_number.trim()) {
        errors.phone_number = ['The phone number field is required.'];
    }

    if (!form.password) {
        errors.password = ['The password field is required.'];
    }

    if (!form.c_password) {
        errors.c_password = ['The confirm password field is required.'];
    } else if (form.password !== form.c_password) {
        errors.c_password = ['The confirm password must match password.'];
    }

    return errors;
}

export default function AddUser() {
    const navigate = useNavigate();
    const { setPageTitle } = useAppContext();

    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [requestError, setRequestError] = useState('');
    const [roleOptions, setRoleOptions] = useState([]);
    const [roleLoadError, setRoleLoadError] = useState('');

    useEffect(() => {
        setPageTitle('Add User');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        fetchRoleOptions()
            .then((roles) => {
                if (!ignore) setRoleOptions(roles);
            })
            .catch((error) => {
                if (!ignore) setRoleLoadError(error.message || 'Failed to load roles.');
            });

        return () => {
            ignore = true;
        };
    }, []);

    const handleRoleToggle = (roleId) => {
        setForm((previous) => ({
            ...previous,
            role_ids: previous.role_ids.includes(roleId)
                ? previous.role_ids.filter((id) => id !== roleId)
                : [...previous.role_ids, roleId],
        }));
        setErrors((previous) => withoutError(previous, 'role_ids'));
    };

    const handleChange = (event) => {
        const { name, value, files } = event.target;
        if (name === 'avatar') {
            const file = files?.[0] || null;
            const preview = file ? URL.createObjectURL(file) : '';
            setForm((previous) => ({ ...previous, avatar: file, avatar_preview: preview }));
        } else {
            setForm((previous) => ({ ...previous, [name]: value }));
        }
        setErrors((previous) => {
            if (!previous[name]) return previous;
            const next = { ...previous };
            delete next[name];
            return next;
        });
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const validationErrors = validateForm(form);
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            setRequestError('');
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setRequestError('');

        try {
            const email = form.email.trim();
            const created = await createUser({
                name: form.name.trim(),
                company_name: form.company_name.trim(),
                phone_number: form.phone_number.trim(),
                avatar: form.avatar,
                email,
                password: form.password,
                c_password: form.c_password,
                role_ids: form.role_ids,
            });

            if (created?.welcome_email_sent === false) {
                toast.warning(
                    `User created, but the welcome email to ${email} could not be sent. Share the sign-in details with them directly.`,
                    { style: { color: '#d97706' }, duration: 8000 },
                );
            } else {
                toast.success(`User created. Sign-in details were emailed to ${email}.`, {
                    style: { color: '#16a34a' },
                });
            }
            navigate('/users');
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to create user.';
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
                backTo="/users"
                backLabel="Back to Users"
                eyebrow="User Access"
                title="Add User"
                description="Create an account and choose what this person can access."
            />

            {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

            <UserForm
                mode="create"
                form={form}
                onChange={handleChange}
                onSubmit={handleSubmit}
                onCancel={() => navigate('/users')}
                isSubmitting={isSubmitting}
                errors={errors}
                avatarPreview={form.avatar_preview}
                submitLabel="Create User"
                submittingLabel="Creating..."
                roleSection={
                    <RoleAssignment
                        roles={roleOptions}
                        selectedIds={form.role_ids}
                        onToggle={handleRoleToggle}
                        error={firstError(errors, 'role_ids')}
                        loadError={roleLoadError}
                        disabled={isSubmitting}
                    />
                }
            />
        </div>
    );
}
