import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader } from '@/components/layout/page';
import RoleForm from '@/components/role/roleForm';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { fetchUsers } from '@/pages/User/api';

import { createRole, fetchPermissionsByCategory } from './api';

const initialForm = {
    name: '',
    permissions: [],
    user_ids: [],
};

export default function AddRole() {
    const navigate = useNavigate();
    const { setPageTitle, can, refreshUser } = useAppContext();
    // Changing who has a role changes those users' access, so it needs update-users.
    const canManageMembers = can('update-users') && can('read-users');

    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isLoading, setIsLoading] = useState(true);
    const [loadError, setLoadError] = useState('');
    const [permissionsByCategory, setPermissionsByCategory] = useState([]);
    const [users, setUsers] = useState([]);

    useEffect(() => {
        setPageTitle('Add Role');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadData() {
            setIsLoading(true);
            setLoadError('');

            try {
                const [groups, userList] = await Promise.all([
                    fetchPermissionsByCategory(),
                    canManageMembers ? fetchUsers() : Promise.resolve([]),
                ]);

                if (!ignore) {
                    setPermissionsByCategory(groups);
                    setUsers(userList);
                }
            } catch (error) {
                if (!ignore) {
                    setLoadError(error.message || 'Failed to load permissions.');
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
    }, [canManageMembers]);

    const handleSubmit = async (event) => {
        event.preventDefault();

        const name = form.name.trim();
        if (!name) {
            setErrors({ name: ['The role name is required.'] });
            return;
        }

        setIsSubmitting(true);
        setErrors({});
        setLoadError('');

        try {
            await createRole({
                name,
                permission_ids: form.permissions,
                ...(canManageMembers ? { user_ids: form.user_ids } : {}),
            });

            // The signed-in user may have been added to the role.
            await refreshUser().catch(() => {});

            toast.success('Role created successfully.', {
                style: { color: '#16a34a' },
            });
            navigate('/roles');
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const message = error.message || 'Failed to create role.';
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
                title="Add Role"
                description="Create a role, choose its permissions, and pick who has it."
            />

            {loadError && <InlineAlert tone="red">{loadError}</InlineAlert>}

            {isLoading ? (
                <LoadingState />
            ) : (
                <RoleForm
                    form={form}
                    setForm={setForm}
                    errors={errors}
                    onClearError={(key) => setErrors((previous) => withoutError(previous, key))}
                    permissionsByCategory={permissionsByCategory}
                    users={users}
                    showMembers={canManageMembers}
                    isSubmitting={isSubmitting}
                    submitLabel="Create Role"
                    submittingLabel="Creating..."
                    onSubmit={handleSubmit}
                    onCancel={() => navigate('/roles')}
                />
            )}
        </div>
    );
}
