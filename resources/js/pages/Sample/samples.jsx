import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { BadgeCheck, ClipboardList, Hourglass, Plus, TriangleAlert } from 'lucide-react';
import { toast } from 'sonner';

import { InlineAlert, PageHeader, PrimaryButton, StatCard, StatGrid } from '@/components/layout/page';
import { orderLabel } from '@/components/order/orderOptions';
import { SHEET_FILTERS } from '@/components/sample/sampleOptions';
import SampleTable from '@/components/sample/table';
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

import { deleteSample, fetchSampleSheet } from './api';

/** What the search box looks through: the order. */
function searchText(order) {
    return [order.customer?.name, order.style, order.item_name, order.buying_office?.name]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
}

/**
 * The sample department's sheet: every order comes here the day the
 * merchandiser creates it (the day its sample submission is requested, side
 * by side with IE and CAD), and the sample department submits its dev sample
 * (how many pieces); the submission date is the day it is submitted, when
 * the merchandiser is emailed.
 */
export default function Samples() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [orders, setOrders] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    const [deletingId, setDeletingId] = useState(null);
    const [orderToDelete, setOrderToDelete] = useState(null);
    const canCreate = can('create-samples');

    useEffect(() => {
        setPageTitle('Sample');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchSampleSheet();
                if (!ignore) {
                    setOrders(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load the sample sheet.');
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
    const activeFilter = SHEET_FILTERS.find((option) => option.value === filter);
    const filtered = orders.filter(
        (order) => (!activeFilter || activeFilter.test(order)) && (!query || searchText(order).includes(query)),
    );
    const pagination = usePagination(filtered, 10);

    const countOf = (value) => orders.filter(SHEET_FILTERS.find((option) => option.value === value).test).length;

    const changeFilter = (value) => {
        setFilter(value);
        pagination.setPage(1);
    };

    const handleConfirmDelete = async () => {
        const sample = orderToDelete?.sample;
        if (!sample) {
            return;
        }

        setDeletingId(sample.id);
        setErrorMessage('');

        try {
            await deleteSample(sample.id);
            // The order stays on the sheet, waiting for its entry again, while its CAD entry is complete.
            setOrders((previous) =>
                previous
                    .map((order) => (order.id === orderToDelete.id ? { ...order, sample: null } : order))
                    .filter((order) => order.cad?.complete || order.sample),
            );
            toast.success('Sample entry deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete the sample entry.';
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
                eyebrow="Sampling"
                title="Sample"
                description="Every order from the day it is created, with its dev sample and its submission against the requested date."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/sample/add')}>
                            <Plus /> Add Sample Entry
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
                    title="Waiting for Sample"
                    value={stat(countOf('none'))}
                    icon={Hourglass}
                    tone="amber"
                    hint="Not submitted yet"
                    onClick={() => changeFilter('none')}
                />
                <StatCard
                    title="Late or Overdue"
                    value={stat(countOf('late'))}
                    icon={TriangleAlert}
                    tone="red"
                    onClick={() => changeFilter('late')}
                />
                <StatCard
                    title="Submitted"
                    value={stat(countOf('submitted'))}
                    icon={BadgeCheck}
                    tone="emerald"
                    hint="Merchandiser emailed"
                    onClick={() => changeFilter('submitted')}
                />
            </StatGrid>

            <SampleTable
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
                onAdd={(orderId) => navigate(`/sample/add?order=${orderId}`)}
                onEdit={(id) => navigate(`/sample/${id}/edit`)}
                onRequestDelete={setOrderToDelete}
                onOpenOrder={(orderId) => navigate(`/order/${orderId}`)}
            />

            <AlertDialog open={Boolean(orderToDelete)} onOpenChange={(open) => !open && setOrderToDelete(null)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete sample entry?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete the sample entry of <strong>{orderLabel(orderToDelete)}</strong>? The
                            order itself is not deleted
                            {orderToDelete?.cad?.complete
                                ? ' and stays on the sheet, waiting for its sample entry.'
                                : '; it leaves the sheet, as CAD has not given its fabric consumption.'}{' '}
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
