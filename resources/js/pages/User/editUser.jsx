import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { AccessDenied } from '@/components/require-permission';
import SignatureField from '@/components/signature/signatureField';
import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import MailAccountPanel from '@/components/user/mailAccountPanel';
import UserForm from '@/components/user/userForm';
import RoleAssignment from '@/components/user/roleAssignment';
import { useAppContext } from '@/context/AppContext';
import { firstError, withoutError } from '@/lib/form-errors';
import { fetchRoleOptions } from '@/pages/Role/api';

import { fetchUser, updateUser } from './api';

const initialForm = {
    name: '',
    company_name: '',
    email: '',
    phone_number: '',
    avatar: null,
    avatar_preview: '',
    password: '',
    c_password: '',
    role_ids: [],
};

// No change to the saved signature.
const SIGNATURE_UNCHANGED = { file: null, remove: false };

export default function EditUser() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, user: authUser, can, isAccessReady, refreshUser } = useAppContext();

    const [form, setForm] = useState(initialForm);
    const [currentRoles, setCurrentRoles] = useState([]);
    const [savedSignatureUrl, setSavedSignatureUrl] = useState(null);
    const [signature, setSignature] = useState(SIGNATURE_UNCHANGED);
    const [roleOptions, setRoleOptions] = useState([]);
    const [roleLoadError, setRoleLoadError] = useState('');
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');

    const isSelfEdit = Number(id) === Number(authUser?.id);
    const canAssignRoles = can('update-users');
    // Only the user connects their own mailbox, and only those who email suppliers need one.
    const showMailbox = isSelfEdit && can('update-orders');
    // Everyone may edit their own profile; editing others needs update-users.
    const canOpen = isSelfEdit || canAssignRoles;
    const backPath = can('read-users') ? '/users' : '/dashboard';

    useEffect(() => {
        setPageTitle(isSelfEdit ? 'My Profile' : 'Edit User');
    }, [setPageTitle, isSelfEdit]);

    useEffect(() => {
        if (!isAccessReady || !canOpen) {
            return;
        }

        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const user = await fetchUser(id);

                if (!ignore) {
                    setForm({
                        name: user?.name || '',
                        company_name: user?.company_name || '',
                        email: user?.email || '',
                        phone_number: user?.phone_number || '',
                        avatar: null,
                        avatar_preview: user?.avatar || '',
                        password: '',
                        c_password: '',
                        role_ids: user?.role_ids || [],
                    });
                    setCurrentRoles(user?.roles || []);
                    setSavedSignatureUrl(user?.signature_url || null);
                    setSignature(SIGNATURE_UNCHANGED);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.message || 'Failed to load user.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadData();

        if (canAssignRoles) {
            fetchRoleOptions()
                .then((roles) => {
                    if (!ignore) setRoleOptions(roles);
                })
                .catch((error) => {
                    if (!ignore) setRoleLoadError(error.message || 'Failed to load roles.');
                });
        }

        return () => {
            ignore = true;
        };
    }, [id, isAccessReady, canOpen, canAssignRoles]);

    const handleChange = (event) => {
        const { name, value, files } = event.target;
        if (name === 'avatar') {
            const file = files?.[0] || null;
            const preview = file ? URL.createObjectURL(file) : (form.avatar_preview || '');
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

    const handleRoleToggle = (roleId) => {
        setForm((previous) => ({
            ...previous,
            role_ids: previous.role_ids.includes(roleId)
                ? previous.role_ids.filter((roleIdItem) => roleIdItem !== roleId)
                : [...previous.role_ids, roleId],
        }));
        setErrors((previous) => withoutError(previous, 'role_ids'));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        if (form.password && form.password !== form.c_password) {
            setErrors({ c_password: ['The confirm password must match password.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            const payload = {
                name: form.name.trim(),
                company_name: form.company_name.trim(),
                email: form.email.trim(),
                phone_number: form.phone_number.trim(),
                avatar: form.avatar,
                // Only the user may change their own signature.
                ...(isSelfEdit
                    ? {
                        signature: signature.file,
                        remove_signature: signature.remove && !signature.file ? '1' : undefined,
                    }
                    : {}),
                password: form.password,
                c_password: form.c_password,
                // Only send roles when allowed to change them; the server rejects it otherwise.
                ...(canAssignRoles ? { role_ids: form.role_ids } : {}),
            };

            await updateUser(id, payload);

            if (isSelfEdit) {
                await refreshUser().catch(() => {});
            }

            toast.success('User updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate(backPath);
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                const message = error.message || 'Failed to update user.';
                setLoadError(message);
                toast.error(message, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    if (!isAccessReady) {
        return <LoadingState />;
    }

    if (!canOpen) {
        return <AccessDenied message="You don't have permission to edit other users." />;
    }

    return (
        <div className="space-y-6">
            <PageHeader
                backTo={backPath}
                backLabel={backPath === '/users' ? 'Back to Users' : 'Back to Dashboard'}
                eyebrow={isSelfEdit ? 'My Account' : 'User Access'}
                title={isSelfEdit ? 'My Profile' : 'Edit User'}
                description={
                    isSelfEdit
                        ? 'Update your details, password and signature.'
                        : 'Update this person’s details, password, and roles.'
                }
            />

            {loadError && <InlineAlert tone="red">{loadError}</InlineAlert>}

            {isLoading ? (
                <LoadingState label="Loading user..." />
            ) : (
                <>
                    <UserForm
                        mode="edit"
                        form={form}
                        onChange={handleChange}
                        onSubmit={handleSubmit}
                        onCancel={() => navigate(backPath)}
                        isSubmitting={isSubmitting}
                        errors={errors}
                        avatarPreview={form.avatar_preview}
                        signatureSection={
                            isSelfEdit ? (
                                <SignatureField
                                    label="Your Signature"
                                    savedUrl={savedSignatureUrl}
                                    file={signature.file}
                                    removed={signature.remove}
                                    emptyLabel="No signature saved"
                                    onAttach={(file) => {
                                        setSignature({ file, remove: false });
                                        setErrors((previous) => withoutError(previous, 'signature'));
                                    }}
                                    onRemove={() => {
                                        setSignature({ file: null, remove: true });
                                        setErrors((previous) => withoutError(previous, 'signature'));
                                    }}
                                    error={firstError(errors, 'signature')}
                                    hint="Draw it, or upload a PNG, JPG or WEBP image (2 MB at most). It is saved when you update your profile."
                                    disabled={isSubmitting}
                                />
                            ) : (
                                <SignatureField
                                    readOnly
                                    savedUrl={savedSignatureUrl}
                                    emptyLabel="No signature saved"
                                    hint={`Only ${form.name || 'this user'} can set or change their signature.`}
                                />
                            )
                        }
                        submitLabel="Update User"
                        submittingLabel="Updating..."
                        roleSection={
                            canAssignRoles ? (
                                <RoleAssignment
                                    roles={roleOptions}
                                    selectedIds={form.role_ids}
                                    onToggle={handleRoleToggle}
                                    error={firstError(errors, 'role_ids')}
                                    loadError={roleLoadError}
                                    disabled={isSubmitting}
                                />
                            ) : (
                                <RoleAssignment mode="readonly" currentRoles={currentRoles} />
                            )
                        }
                        roleDescription={
                            canAssignRoles
                                ? 'The user gets every permission in the roles you select.'
                                : 'Your roles decide which pages and actions you can use.'
                        }
                    />

                    {showMailbox && <MailAccountPanel email={authUser?.email} onChanged={() => refreshUser().catch(() => {})} />}
                </>
            )}
        </div>
    );
}
