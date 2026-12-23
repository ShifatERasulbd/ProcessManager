import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ClipboardList, Hourglass, Plus, Timer, TriangleAlert } from 'lucide-react';
import { toast } from 'sonner';

import { DEADLINE_FILTERS, STANDARD_DAYS, hasOwnDeadline } from '@/components/deadline/deadlineOptions';
import DeadlineTable from '@/components/deadline/table';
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

import { deleteDeadline, fetchDeadlines } from './api';

const filterFor = (value) => DEADLINE_FILTERS.find((option) => option.value === value);

/** Every order with its IE and CAD deadline. */
export default function Deadlines() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [orders, setOrders] = useState([]);
    const [standard, setStandard] = useState(STANDARD_DAYS);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [deletingId, setDeletingId] = useState(null);
    const [orderToDelete, setOrderToDelete] = useState(null);
    const canCreate = can('create-deadlines');
    const canUpdate = can('update-deadlines');
    const canDelete = can('delete-deadlines');

    useEffect(() => {
        setPageTitle('Deadlines');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchDeadlines();
                if (!ignore) {
                    setOrders(data.orders);
                    setStandard(data.standard ?? STANDARD_DAYS);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load deadlines.');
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

    const count = (value) => orders.filter((order) => filterFor(value).matches(order, standard)).length;

    const q = search.trim().toLowerCase();
    const filtered = orders.filter((order) => {
        const matchesSearch =
            !q || [order.customer?.name, order.style, order.item_name, order.buying_office?.name].join(' ').toLowerCase().includes(q);
        const matchesFilter = filter === 'all' || filterFor(filter).matches(order, standard);

        return matchesSearch && matchesFilter;
    });

    const pagination = usePagination(filtered, 10);

    const showOnly = (value) => {
        setFilter((current) => (current === value ? 'all' : value));
        pagination.setPage(1);
    };

    const handleConfirmDelete = async () => {
        if (!orderToDelete) {
            return;
        }

        const { id } = orderToDelete;
        setDeletingId(id);
        setErrorMessage('');

        try {
            const result = await deleteDeadline(id);
            setOrders((previous) => previous.map((order) => (order.id === id ? { ...order, ie_days: null, cad_days: null } : order)));
            toast.success(result?.message || 'Deadline deleted.', { style: { color: '#16a34a' } });
        } catch (error) {
            const message = error.message || 'Failed to delete the deadline.';
            setErrorMessage(message);
            toast.error(message, { style: { color: '#dc2626' } });
        } finally {
            setOrderToDelete(null);
            setDeletingId(null);
        }
    };

    const stat = (value) => (isLoading ? '—' : value);
    const canAddAny = orders.some((order) => !hasOwnDeadline(order));

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Technical"
                title="Deadlines"
                description="How many days IE and CAD each have for every order."
                actions={
                    canCreate &&
                    !isLoading &&
                    canAddAny && (
                        <PrimaryButton onClick={() => navigate('/deadline/add')}>
                            <Plus /> Add Deadline
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Orders" value={stat(orders.length)} icon={ClipboardList} tone="blue" onClick={() => showOnly('all')} />
                <StatCard title="Own Deadline" value={stat(count('own'))} icon={Timer} tone="violet" onClick={() => showOnly('own')} />
                <StatCard title="IE Late or Overdue" value={stat(count('ie-late'))} icon={Hourglass} tone="amber" onClick={() => showOnly('ie-late')} />
                <StatCard title="CAD Late or Overdue" value={stat(count('cad-late'))} icon={TriangleAlert} tone="red" onClick={() => showOnly('cad-late')} />
            </StatGrid>

            <DeadlineTable
                orders={orders}
                rows={pagination.rows}
                standard={standard}
                isLoading={isLoading}
                search={search}
                onSearchChange={(value) => {
                    setSearch(value);
                    pagination.setPage(1);
                }}
                filter={filter}
                onFilterChange={(value) => {
                    setFilter(value);
                    pagination.setPage(1);
                }}
                pagination={pagination}
                deletingId={deletingId}
                onAdd={(order) => navigate(`/deadline/add?order=${order.id}`)}
                onEdit={(order) => navigate(`/deadline/${order.id}/edit`)}
                onRequestDelete={setOrderToDelete}
                canCreate={canCreate}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog open={Boolean(orderToDelete)} onOpenChange={(open) => !open && setOrderToDelete(null)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete the deadline of style {orderToDelete?.style}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            The order goes back to the standard {standard.ie_days} days for IE and {standard.cad_days} days for CAD. You can
                            set its own deadline again at any time.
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
