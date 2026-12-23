import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CalendarPlus, ClipboardList, Factory, Phone, Plus } from 'lucide-react';
import { toast } from 'sonner';

import FabricMillTable from '@/components/fabricMill/table';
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
import { useAppContext } from '@/context/AppContext';

import { deleteFabricMill, fetchFabricMills } from './api';

function addedThisMonth(mill) {
    if (!mill.created_at) {
        return false;
    }

    const added = new Date(mill.created_at);
    const now = new Date();
    return added.getFullYear() === now.getFullYear() && added.getMonth() === now.getMonth();
}

export default function FabricMills() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [mills, setMills] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [millToDelete, setMillToDelete] = useState(null);
    const canCreate = can('create-fabric-mills');
    const canUpdate = can('update-fabric-mills');
    const canDelete = can('delete-fabric-mills');

    useEffect(() => {
        setPageTitle('Fabric Mills');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadMills() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchFabricMills();
                if (!ignore) {
                    setMills(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load fabric mills.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadMills();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!millToDelete) {
            return;
        }

        const id = millToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteFabricMill(id);
            setMills((previous) => previous.filter((mill) => mill.id !== id));
            toast.success('Fabric mill deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete fabric mill.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setMillToDelete(null);
            setDeletingId(null);
        }
    };

    const stat = (value) => (isLoading ? '—' : value);
    const usedIn = millToDelete?.orders_count ?? 0;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Fabric Mill Management"
                title="Fabric Mills"
                description="The fabric mills merchandisers pick from for each order's Fabric Mill Name."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/fabric-mill/add')}>
                            <Plus /> Add Fabric Mill
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Fabric Mills" value={stat(mills.length)} icon={Factory} tone="blue" />
                <StatCard
                    title="Used in Orders"
                    value={stat(mills.filter((mill) => mill.orders_count > 0).length)}
                    icon={ClipboardList}
                    tone="emerald"
                />
                <StatCard
                    title="With Phone"
                    value={stat(mills.filter((mill) => mill.phone).length)}
                    icon={Phone}
                    tone="amber"
                />
                <StatCard
                    title="Added This Month"
                    value={stat(mills.filter(addedThisMonth).length)}
                    icon={CalendarPlus}
                    tone="violet"
                />
            </StatGrid>

            <FabricMillTable
                mills={mills}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/fabric-mill/${id}/edit`)}
                onRequestDelete={setMillToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog open={Boolean(millToDelete)} onOpenChange={(open) => !open && setMillToDelete(null)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete fabric mill?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {usedIn > 0 ? (
                                <>
                                    <strong>{millToDelete?.name}</strong> is the fabric mill of {usedIn}{' '}
                                    {usedIn === 1 ? 'order' : 'orders'}, so it cannot be deleted yet. Change the sourcing of{' '}
                                    {usedIn === 1 ? 'that order' : 'those orders'} to another mill first.
                                </>
                            ) : (
                                <>
                                    Are you sure you want to delete <strong>{millToDelete?.name}</strong>? This action
                                    cannot be undone.
                                </>
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>{usedIn > 0 ? 'Close' : 'Cancel'}</AlertDialogCancel>
                        {usedIn === 0 && (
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
                        )}
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
