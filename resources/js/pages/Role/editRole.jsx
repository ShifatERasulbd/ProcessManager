import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import RoleForm from '@/components/role/roleForm';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { fetchUsers } from '@/pages/User/api';

import { fetchPermissionsByCategory, fetchRole, updateRole } from './api';

const initialForm = {
    name: '',
    permissions: [],
    user_ids: [],
};

export default function EditRole() {
    const { id } = useParams();
    const navigate = useNavigate();
    const { setPageTitle, can, refreshUser } = useAppContext();
    // Changing who has a role changes those users' access, so it needs update-users.
    const canManageMembers = can('update-users') && can('read-users');

    const [role, setRole] = useState(null);
    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [permissionsByCategory, setPermissionsByCategory] = useState([]);
    const [users, setUsers] = useState([]);

    useEffect(() => {
        setPageTitle('Edit Role');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const [roleData, groups, userList] = await Promise.all([
                    fetchRole(id),
                    fetchPermissionsByCategory(),
                    canManageMembers ? fetchUsers() : Promise.resolve([]),
                ]);

                if (!ignore) {
                    setRole(roleData);
                    setForm({
                        name: roleData?.name || '',
                        permissions: roleData?.permission_ids || (roleData?.permissions || []).map((permission) => permission.id),
                        user_ids: (roleData?.users || []).map((user) => user.id),
                    });
                    setPermissionsByCategory(groups);
                    setUsers(userList);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.message || 'Failed to load role.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadData();

        return () => {
            ignore = true;
        };
    }, [id, canManageMembers]);

    const isProtected = Boolean(role?.is_protected);

    let readOnlyMessage = '';
    if (role && role.can_edit === false) {
        readOnlyMessage = isProtected
            ? 'Only a Super Admin can change who has this role.'
            : "You can't edit this role because it includes permissions you don't have.";
    } else if (isProtected && !canManageMembers) {
        readOnlyMessage = 'You need permission to update users to change who has this role.';
    }

    const handleSubmit = async (event) => {
        event.preventDefault();

        const name = form.name.trim();
        if (!isProtected && !name) {
            setErrors({ name: ['The role name is required.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            const members = canManageMembers ? { user_ids: form.user_ids } : {};
            // The Super Admin role's name and permissions are fixed; only members change.
            const payload = isProtected ? members : { name, permission_ids: form.permissions, ...members };

            await updateRole(id, payload);

            // The signed-in user may have gained or lost access through this role.
            await refreshUser().catch(() => {});

            toast.success('Role updated successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/roles');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to update role.';
                setLoadError(message);
                toast.error(message, {
                    style: { color: '#dc2626' },
                });
            }
        } finally {
            setIsSubmitting(false);
        }
    };

    return (
        <div className="space-y-6">
            <PageHeader
                backTo="/roles"
                backLabel="Back to Roles"
                eyebrow="User Access"
                title={role ? `Edit ${role.name}` : 'Edit Role'}
                description="Update the role's permissions and who has it."
            />

            {loadError && <InlineAlert tone="red">{loadError}</InlineAlert>}

            {isLoading ? (
                <LoadingState />
            ) : !role ? (
                !loadError && <InlineAlert tone="red">Role not found.</InlineAlert>
            ) : (
                <RoleForm
                    form={form}
                    setForm={setForm}
                    errors={errors}
                    onClearError={(key) => setErrors((previous) => withoutError(previous, key))}
                    permissionsByCategory={permissionsByCategory}
                    users={users}
                    showMembers={canManageMembers}
                    isProtected={isProtected}
                    readOnly={Boolean(readOnlyMessage)}
                    readOnlyMessage={readOnlyMessage}
                    isSubmitting={isSubmitting}
                    submitLabel="Update Role"
                    submittingLabel="Updating..."
                    onSubmit={handleSubmit}
                    onCancel={() => navigate('/roles')}
                />
            )}
        </div>
    );
}
