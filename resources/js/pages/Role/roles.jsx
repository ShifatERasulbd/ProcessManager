import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Plus, ShieldCheck, ShieldOff, ShieldPlus, UserCheck } from 'lucide-react';
import { toast } from 'sonner';

import { InlineAlert, PageHeader, PrimaryButton, StatCard, StatGrid } from '@/components/layout/page';
import { RoleTable } from '@/components/role/table';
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
import { useAppContext } from '@/context/AppContext';

import { deleteRole, fetchRoles } from './api';

export default function Roles() {
  const navigate = useNavigate();
  const { setPageTitle, can, refreshUser } = useAppContext();
  const [roles, setRoles] = useState([]);
  const [isLoading, setIsLoading] = useState(true);
  const [errorMessage, setErrorMessage] = useState('');
  const [deletingId, setDeletingId] = useState(null);
  const [roleToDelete, setRoleToDelete] = useState(null);
  const canCreate = can('create', 'roles');
  const canUpdate = can('update', 'roles');
  const canDelete = can('delete', 'roles');

  useEffect(() => {
    setPageTitle('Roles');
  }, [setPageTitle]);

  useEffect(() => {
    let ignore = false;

    async function loadRoles() {
      setIsLoading(true);
      setErrorMessage('');

      try {
        const data = await fetchRoles();
        if (!ignore) {
          setRoles(Array.isArray(data) ? data : []);
        }
      } catch (error) {
        if (!ignore) {
          setErrorMessage(error.message || 'Failed to load roles.');
        }
      } finally {
        if (!ignore) {
          setIsLoading(false);
        }
      }
    }

    loadRoles();

    return () => {
      ignore = true;
    };
  }, []);

  const handleConfirmDelete = async () => {
    if (!roleToDelete) {
      return;
    }

    const id = roleToDelete.id;

    setDeletingId(id);
    setErrorMessage('');

    try {
      await deleteRole(id);
      setRoles((previous) => (Array.isArray(previous) ? previous : []).filter((role) => role.id !== id));
      // The signed-in user may have had this role.
      refreshUser().catch(() => {});
      toast.success('Role deleted successfully.', {
        style: { color: '#16a34a' },
      });
      setRoleToDelete(null);
    } catch (error) {
      const message = error.message || 'Failed to delete role.';
      setErrorMessage(message);
      toast.error(message, {
        style: { color: '#dc2626' },
      });
    } finally {
      setDeletingId(null);
    }
  };

  const customRoles = roles.filter((role) => !role.is_protected).length;
  const rolesInUse = roles.filter((role) => role.users_count > 0).length;
  const stat = (value) => (isLoading ? '—' : value);

  return (
    <div className="space-y-6">
      <PageHeader
        eyebrow="User Access"
        title="Roles"
        description="Group permissions into roles, then give roles to users."
        actions={
          canCreate && (
            <PrimaryButton onClick={() => navigate('/roles/add')}>
              <Plus /> Add Role
            </PrimaryButton>
          )
        }
      />

      {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

      <StatGrid>
        <StatCard title="Total Roles" value={stat(roles.length)} icon={ShieldCheck} tone="blue" />
        <StatCard title="Custom Roles" value={stat(customRoles)} icon={ShieldPlus} tone="violet" />
        <StatCard title="Roles in Use" value={stat(rolesInUse)} icon={UserCheck} tone="emerald" />
        <StatCard title="Unused Roles" value={stat(roles.length - rolesInUse)} icon={ShieldOff} tone="amber" />
      </StatGrid>

      <RoleTable
        roles={roles}
        isLoading={isLoading}
        onEdit={(id) => navigate(`/roles/${id}/edit`)}
        onRequestDelete={setRoleToDelete}
        deletingId={deletingId}
        canUpdate={canUpdate}
        canDelete={canDelete}
      />

      <AlertDialog open={roleToDelete !== null} onOpenChange={(open) => !open && setRoleToDelete(null)}>
        <AlertDialogContent className="rounded-2xl">
          <AlertDialogHeader>
            <AlertDialogTitle>Delete role?</AlertDialogTitle>
            <AlertDialogDescription>
              Are you sure you want to delete <strong>{roleToDelete?.name}</strong>? This action cannot be undone.
              {roleToDelete?.users_count > 0 && (
                <>
                  {' '}
                  {roleToDelete.users_count === 1 ? '1 user has' : `${roleToDelete.users_count} users have`} this role
                  and will lose the access it gives.
                </>
              )}
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              variant="destructive"
              onClick={handleConfirmDelete}
              disabled={deletingId === roleToDelete?.id}
            >
              {deletingId === roleToDelete?.id ? 'Deleting...' : 'Delete'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  );
}
