import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CircleCheck, CircleDashed, ClipboardList, Plus, Store } from 'lucide-react';
import { toast } from 'sonner';

import BuyingOfficeTable from '@/components/buyingOffice/table';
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

import { deleteBuyingOffice, fetchBuyingOffices } from './api';

export default function BuyingOffices() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [buyingOffices, setBuyingOffices] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [buyingOfficeToDelete, setBuyingOfficeToDelete] = useState(null);
    const canCreate = can('create-buying-offices');
    const canUpdate = can('update-buying-offices');
    const canDelete = can('delete-buying-offices');

    useEffect(() => {
        setPageTitle('Buying Offices');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadBuyingOffices() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchBuyingOffices();
                if (!ignore) {
                    setBuyingOffices(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load buying offices.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadBuyingOffices();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!buyingOfficeToDelete) {
            return;
        }

        const id = buyingOfficeToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteBuyingOffice(id);
            setBuyingOffices((previous) => previous.filter((buyingOffice) => buyingOffice.id !== id));
            toast.success('Buying office deleted successfully.', {
                style: { color: '#16a34a' },
            });
            setBuyingOfficeToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete buying office.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
            setBuyingOfficeToDelete(null);
        } finally {
            setDeletingId(null);
        }
    };

    const inUse = buyingOffices.filter((buyingOffice) => buyingOffice.orders_count > 0).length;
    const totalOrders = buyingOffices.reduce((sum, buyingOffice) => sum + Number(buyingOffice.orders_count || 0), 0);
    const stat = (value) => (isLoading ? '—' : value);

    // Orders keep their buying office, so one that is in use cannot be deleted.
    const blockingOrders = buyingOfficeToDelete?.orders_count ?? 0;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Buying Office Management"
                title="Buying Offices"
                description="Manage the buying offices orders are placed through."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/buying-office/add')}>
                            <Plus /> Add Buying Office
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Buying Offices" value={stat(buyingOffices.length)} icon={Store} tone="blue" />
                <StatCard title="In Use" value={stat(inUse)} icon={CircleCheck} tone="emerald" />
                <StatCard title="Unused" value={stat(buyingOffices.length - inUse)} icon={CircleDashed} tone="amber" />
                <StatCard title="Total Orders" value={stat(totalOrders.toLocaleString())} icon={ClipboardList} tone="violet" />
            </StatGrid>

            <BuyingOfficeTable
                buyingOffices={buyingOffices}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/buying-office/${id}/edit`)}
                onRequestDelete={setBuyingOfficeToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog
                open={Boolean(buyingOfficeToDelete)}
                onOpenChange={(open) => !open && setBuyingOfficeToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {blockingOrders > 0 ? 'Buying office in use' : 'Delete buying office?'}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {blockingOrders > 0 ? (
                                <>
                                    <strong>{buyingOfficeToDelete?.name}</strong> is used on{' '}
                                    {blockingOrders === 1 ? '1 order' : `${blockingOrders} orders`}, so it cannot be deleted.
                                    Move {blockingOrders === 1 ? 'that order' : 'those orders'} to another buying office first.
                                </>
                            ) : (
                                <>
                                    Are you sure you want to delete <strong>{buyingOfficeToDelete?.name}</strong>? This action
                                    cannot be undone.
                                </>
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>
                            {blockingOrders > 0 ? 'Close' : 'Cancel'}
                        </AlertDialogCancel>
                        {blockingOrders === 0 && (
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
