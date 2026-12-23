import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarClock, CalendarPlus, Globe, Loader2, MailCheck, Plus, UserCheck } from 'lucide-react';
import { toast } from 'sonner';

import ApprovalEmailTable, { formatAddedOn } from '@/components/approvalEmail/table';
import { InlineAlert, PageHeader, PrimaryButton, StatCard, StatGrid } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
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

import { addSuperiorEmails, deleteApprovalEmail, fetchApprovalEmails } from './api';

export default function ApprovalEmails() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [approvalEmails, setApprovalEmails] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [approvalEmailToDelete, setApprovalEmailToDelete] = useState(null);
    const [isAddingSuperiors, setIsAddingSuperiors] = useState(false);
    const canCreate = can('create-approval-email');
    const canUpdate = can('update-approval-email');
    const canDelete = can('delete-approval-email');

    useEffect(() => {
        setPageTitle('Approval Emails');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadApprovalEmails() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchApprovalEmails();
                if (!ignore) {
                    setApprovalEmails(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load approval emails.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadApprovalEmails();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!approvalEmailToDelete) {
            return;
        }

        const id = approvalEmailToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteApprovalEmail(id);
            setApprovalEmails((previous) => previous.filter((approvalEmail) => approvalEmail.id !== id));
            toast.success('Approval email deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete approval email.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setApprovalEmailToDelete(null);
            setDeletingId(null);
        }
    };

    // Adds the emails of the users with the Superior role (see config/permissions.php).
    const handleSetSuperiorEmail = async () => {
        setIsAddingSuperiors(true);
        setErrorMessage('');

        try {
            const { added = [], already_listed: alreadyListed = [], superiors = 0 } = await addSuperiorEmails();

            if (added.length > 0) {
                setApprovalEmails((previous) =>
                    [...previous, ...added].sort((a, b) => a.email.localeCompare(b.email)),
                );
                toast.success(
                    added.length === 1
                        ? `${added[0].email} is now an approval email.`
                        : `${added.length} superior emails are now approval emails.`,
                    { style: { color: '#16a34a' } },
                );
            } else if (superiors === 0) {
                toast.error('No user has the Superior role. Give a user that role first.', {
                    style: { color: '#dc2626' },
                });
            } else {
                toast.info(
                    alreadyListed.length === 1
                        ? `${alreadyListed[0]} is already an approval email.`
                        : 'Every superior email is already an approval email.',
                );
            }
        } catch (error) {
            const message = error.message || 'Failed to set the superior email.';
            setErrorMessage(message);
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setIsAddingSuperiors(false);
        }
    };

    const now = new Date();
    const addedThisMonth = approvalEmails.filter((approvalEmail) => {
        const created = new Date(approvalEmail.created_at);
        return created.getFullYear() === now.getFullYear() && created.getMonth() === now.getMonth();
    }).length;
    const domains = new Set(approvalEmails.map((approvalEmail) => approvalEmail.email.split('@')[1])).size;
    const lastAdded = approvalEmails.reduce(
        (latest, approvalEmail) => (!latest || approvalEmail.created_at > latest ? approvalEmail.created_at : latest),
        null,
    );
    const stat = (value) => (isLoading ? '—' : value);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Approval"
                title="Approval Emails"
                description="Manage the email addresses that receive approval requests."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/approval-email/add')}>
                            <Plus /> Add Email
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Emails" value={stat(approvalEmails.length)} icon={MailCheck} tone="blue" />
                <StatCard title="Added This Month" value={stat(addedThisMonth)} icon={CalendarPlus} tone="emerald" />
                <StatCard title="Email Domains" value={stat(domains)} icon={Globe} tone="violet" />
                <StatCard title="Last Added" value={stat(formatAddedOn(lastAdded))} icon={CalendarClock} tone="amber" />
            </StatGrid>

            <ApprovalEmailTable
                approvalEmails={approvalEmails}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/approval-email/${id}/edit`)}
                onRequestDelete={setApprovalEmailToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
                headerAction={
                    canCreate && (
                        <Button
                            type="button"
                            variant="outline"
                            className="rounded-xl border-blue-200 text-blue-700 hover:bg-blue-50 hover:text-blue-800"
                            onClick={handleSetSuperiorEmail}
                            disabled={isLoading || isAddingSuperiors}
                            title="Add the email of every user with the Superior role"
                        >
                            {isAddingSuperiors ? <Loader2 className="animate-spin" /> : <UserCheck />}
                            {isAddingSuperiors ? 'Setting...' : 'Set Superior Email'}
                        </Button>
                    )
                }
            />

            <AlertDialog
                open={Boolean(approvalEmailToDelete)}
                onOpenChange={(open) => !open && setApprovalEmailToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete approval email?</AlertDialogTitle>
                        <AlertDialogDescription>
                            <strong>{approvalEmailToDelete?.email}</strong> will no longer receive approval requests.
                            This action cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={deletingId !== null}
                            onClick={(event) => {
                                // Keep the dialog open until the request finishes.
                                event.preventDefault();
                                handleConfirmDelete();
                            }}
                        >
                            {deletingId !== null ? 'Deleting...' : 'Delete'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
