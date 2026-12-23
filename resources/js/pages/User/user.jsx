import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus, ShieldCheck, UserCheck, Users as UsersIcon, UserX } from 'lucide-react';
import { toast } from 'sonner';

import { InlineAlert, PageHeader, PrimaryButton, StatCard, StatGrid } from '@/components/layout/page';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import UserTable from '@/components/user/table';
import { useAppContext } from '@/context/AppContext';

import { deleteUser, fetchUsers } from './api';

export default function Users() {
    const navigate = useNavigate();
    const { setPageTitle, can, user: authUser } = useAppContext();
    const [users, setUsers] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [userToDelete, setUserToDelete] = useState(null);
    const canCreate = can('create-users');
    const canUpdate = can('update-users');
    const canDelete = can('delete-users');

    useEffect(() => {
        setPageTitle('Users');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadUsers() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchUsers();
                if (!ignore) {
                    setUsers(Array.isArray(data) ? data : []);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load users.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadUsers();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!userToDelete) {
            return;
        }

        const id = userToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteUser(id);
            setUsers((previous) => (Array.isArray(previous) ? previous : []).filter((user) => user.id !== id));
            toast.success('User deleted successfully.', {
                style: { color: '#16a34a' },
            });
            setUserToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete user.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setDeletingId(null);
        }
    };

    const withRole = users.filter((user) => (user.roles || []).length > 0).length;
    const superAdmins = users.filter((user) => (user.roles || []).some((role) => role.slug === 'super-admin')).length;
    const stat = (value) => (isLoading ? '—' : value);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="User Access"
                title="Users"
                description="Manage who can sign in and which roles they have."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/users/add')}>
                            <Plus /> Add User
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Users" value={stat(users.length)} icon={UsersIcon} tone="blue" />
                <StatCard title="With a Role" value={stat(withRole)} icon={UserCheck} tone="emerald" />
                <StatCard title="Without a Role" value={stat(users.length - withRole)} icon={UserX} tone="amber" />
                <StatCard title="Super Admins" value={stat(superAdmins)} icon={ShieldCheck} tone="violet" />
            </StatGrid>

            <UserTable
                users={users}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/users/${id}/edit`)}
                onRequestDelete={setUserToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
                currentUserId={authUser?.id}
            />

            <AlertDialog
                open={Boolean(userToDelete)}
                onOpenChange={(open) => !open && setUserToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete user?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete <strong>{userToDelete?.name}</strong>? They will no longer be
                            able to sign in. This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={deletingId !== null}
                            onClick={handleConfirmDelete}
                        >
                            {deletingId !== null ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
