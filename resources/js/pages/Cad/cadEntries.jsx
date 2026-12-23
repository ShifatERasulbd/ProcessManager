import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlarmClock, CheckCheck, ClipboardList, Hourglass, Plus } from 'lucide-react';
import { toast } from 'sonner';

import { matchesCadFilter } from '@/components/cad/cadOptions';
import { orderLabel } from '@/components/order/orderOptions';
import CadTable from '@/components/cad/table';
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
import { usePagination } from '@/hooks/use-pagination';

import { deleteCadEntry, fetchCadSheet } from './api';

/** What the search box looks through: the order. */
function searchText(order) {
    return [order.customer?.name, order.style, order.item_name, order.buying_office?.name]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
}

/**
 * The CAD department's sheet: every order is requested from CAD here the day
 * the merchandiser creates it (side by side with IE and the sample
 * department), and CAD gives its fabric consumption per piece.
 */
export default function CadEntries() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [orders, setOrders] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [deletingId, setDeletingId] = useState(null);
    const [orderToDelete, setOrderToDelete] = useState(null);
    const canCreate = can('create-cad');
    const canUpdate = can('update-cad');
    const canDelete = can('delete-cad');

    useEffect(() => {
        setPageTitle('CAD');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchCadSheet();
                if (!ignore) {
                    setOrders(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load the CAD sheet.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        load();

        return () => {
            ignore = true;
        };
    }, []);

    const query = search.trim().toLowerCase();
    const filtered = orders.filter(
        (order) =>
            matchesCadFilter(order, filter) && (!query || searchText(order).includes(query)),
    );
    const pagination = usePagination(filtered, 10);

    const countOf = (filterValue) => orders.filter((order) => matchesCadFilter(order, filterValue)).length;

    const changeFilter = (value) => {
        setFilter(value);
        pagination.setPage(1);
    };

    const handleConfirmDelete = async () => {
        const entry = orderToDelete?.cad_entry;
        if (!entry) {
            return;
        }

        setDeletingId(entry.id);
        setErrorMessage('');

        try {
            await deleteCadEntry(entry.id);
            // The order stays on the sheet, waiting for CAD again.
            setOrders((previous) => previous.map((order) => (order.id === orderToDelete.id ? { ...order, cad_entry: null } : order)));
            toast.success('CAD entry deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete the CAD entry.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setOrderToDelete(null);
            setDeletingId(null);
        }
    };

    const stat = (value) => (isLoading ? '—' : value);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Technical"
                title="CAD"
                description="Every order is requested from CAD the day it is created, with no need to wait for IE. CAD gives its fabric consumption per piece."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/cad/add')}>
                            <Plus /> Add CAD Entry
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard
                    title="Orders"
                    value={stat(orders.length)}
                    icon={ClipboardList}
                    tone="blue"
                    hint="Requested the day they were created"
                    onClick={() => changeFilter('all')}
                />
                <StatCard
                    title="Waiting for CAD"
                    value={stat(countOf('waiting'))}
                    icon={Hourglass}
                    tone="amber"
                    hint="No fabric consumption yet"
                    onClick={() => changeFilter('waiting')}
                />
                <StatCard
                    title="Received"
                    value={stat(countOf('complete'))}
                    icon={CheckCheck}
                    tone="emerald"
                    hint="Fabric consumption given"
                    onClick={() => changeFilter('complete')}
                />
                <StatCard
                    title="Late"
                    value={stat(countOf('late'))}
                    icon={AlarmClock}
                    tone="red"
                    hint="Overdue, or received after the deadline"
                    onClick={() => changeFilter('late')}
                />
            </StatGrid>

            <CadTable
                orders={orders}
                rows={pagination.rows}
                isLoading={isLoading}
                search={search}
                onSearchChange={(value) => {
                    setSearch(value);
                    pagination.setPage(1);
                }}
                filter={filter}
                onFilterChange={changeFilter}
                pagination={pagination}
                deletingId={deletingId}
                canCreate={canCreate}
                canUpdate={canUpdate}
                canDelete={canDelete}
                onAdd={(orderId) => navigate(`/cad/add?order=${orderId}`)}
                onEdit={(id) => navigate(`/cad/${id}/edit`)}
                onRequestDelete={setOrderToDelete}
                onOpenOrder={(orderId) => navigate(`/order/${orderId}`)}
            />

            <AlertDialog open={Boolean(orderToDelete)} onOpenChange={(open) => !open && setOrderToDelete(null)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete CAD entry?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete the CAD entry of <strong>{orderLabel(orderToDelete)}</strong>? The
                            order itself is not deleted and stays on the sheet, waiting for CAD. This action cannot be undone.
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
