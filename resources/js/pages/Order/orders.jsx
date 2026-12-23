import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ClipboardList, Clock, Package, Plus, TriangleAlert } from 'lucide-react';
import { toast } from 'sonner';

import { InlineAlert, PageHeader, PrimaryButton, StatCard, StatGrid } from '@/components/layout/page';
import { buyerDeadlineStatus, orderStatus } from '@/components/order/orderOptions';
import OrderTable from '@/components/order/table';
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

import { approveOrder, deleteOrder, fetchOrders } from './api';

// The tabs, in order. `value` is the ?status= in the address ('all' has none)
// and, for the others, an orderStatus. New orders start in progress, with IE,
// CAD and sample working side by side; they come to a superior for approval
// once all three are done.
const TABS = [
    {
        value: 'all',
        label: 'All Orders',
        tableTitle: 'All Orders',
        tableDescription: 'Every order with its approval status and buyer deadline, newest inquiry first.',
        emptyTitle: 'No orders yet',
        emptyDescription: 'Create the first order to start tracking costing.',
    },
    {
        value: 'in_progress',
        label: 'In Progress',
        tableTitle: 'In Progress',
        tableDescription: 'Orders IE, CAD or sample are still working on, newest inquiry first.',
        emptyTitle: 'Nothing in progress',
        emptyDescription: 'New orders appear here until IE, CAD and sample have all done their part and the sourcing is filled in.',
    },
    {
        value: 'pending',
        label: 'Pending Approval',
        tableTitle: 'Pending Approval',
        tableDescription: 'Orders IE, CAD, sample and sourcing are done with, waiting for a superior to approve them, newest inquiry first.',
        emptyTitle: 'Nothing waiting for approval',
        emptyDescription: 'Orders appear here once IE, CAD and sample have all done their part and the sourcing is filled in, until a superior approves them.',
    },
    {
        value: 'approved',
        label: 'Approved',
        tableTitle: 'Approved Orders',
        tableDescription: 'Approved orders, ready to email to suppliers, newest inquiry first.',
        emptyTitle: 'No approved orders yet',
        emptyDescription: 'Orders appear here once a superior approves them.',
    },
];

const tabFor = (value) => TABS.find((tab) => tab.value === value) ?? TABS[0];

/** Every order, with tabs for where it stands. ?status=in_progress, ?status=pending or ?status=approved opens that tab. */
export default function Orders() {
    const [searchParams, setSearchParams] = useSearchParams();
    const tab = tabFor(searchParams.get('status'));
    const navigate = useNavigate();
    const { setPageTitle, can, user } = useAppContext();
    const [orders, setOrders] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [orderToDelete, setOrderToDelete] = useState(null);
    const [approvingId, setApprovingId] = useState(null);
    const [orderToApprove, setOrderToApprove] = useState(null);
    const canCreate = can('create-orders');
    const canUpdate = can('update-orders');
    const canDelete = can('delete-orders');
    // Only superiors (users with the Superior role) may approve, Super Admins
    // included only if they have that role. The table offers it on pending orders.
    const canApprove = Boolean(user?.is_superior);
    // Sending needs the update permission; the table offers it on approved orders only.
    const canEmailSuppliers = canUpdate;

    useEffect(() => {
        setPageTitle('Orders');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadOrders() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchOrders();
                if (!ignore) {
                    setOrders(Array.isArray(data) ? data : []);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load orders.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadOrders();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!orderToDelete) {
            return;
        }

        const id = orderToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteOrder(id);
            setOrders((previous) => (Array.isArray(previous) ? previous : []).filter((order) => order.id !== id));
            toast.success('Order deleted successfully.', {
                style: { color: '#16a34a' },
            });
            setOrderToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete order.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setDeletingId(null);
        }
    };

    const handleConfirmApprove = async () => {
        if (!orderToApprove) {
            return;
        }

        const id = orderToApprove.id;
        setApprovingId(id);
        setErrorMessage('');

        try {
            const approved = await approveOrder(id);
            // The order moves from Pending Approval to Approved.
            setOrders((previous) =>
                (Array.isArray(previous) ? previous : []).map((order) =>
                    order.id === id ? { ...order, ...approved, approval: 'approved' } : order,
                ),
            );
            toast.success('Order approved. It is now under the Approved tab.', {
                style: { color: '#16a34a' },
            });
            setOrderToApprove(null);
        } catch (error) {
            const message = error.message || 'Failed to approve order.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setApprovingId(null);
        }
    };

    const countFor = (value) => (value === 'all' ? orders.length : orders.filter((order) => orderStatus(order) === value).length);
    const tabs = TABS.map(({ value, label }) => ({ value, label, count: isLoading ? null : countFor(value) }));
    const changeTab = (value) => setSearchParams(value === 'all' ? {} : { status: value }, { replace: true });

    // The cards count the orders in the open tab.
    const visible = tab.value === 'all' ? orders : orders.filter((order) => orderStatus(order) === tab.value);
    const totalQty = visible.reduce((sum, order) => sum + Number(order.order_qty || 0), 0);
    const pendingSourcing = visible.filter((order) => !order.sourcing_complete).length;
    // Not approved by the day the buyer wants the costing.
    const overdue = visible.filter((order) => buyerDeadlineStatus(order.costing_requested_date, order.approval === 'approved').late).length;
    const stat = (value) => (isLoading ? '—' : value);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Order Management"
                title="Orders"
                description="Every order with where it stands and its buyer deadline. IE, CAD and sample work side by side from the day an order is created; approval comes last, once all three are done and the sourcing is filled in."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/order/add')}>
                            <Plus /> Create Order
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title={tab.value === 'all' ? 'Total Orders' : tab.tableTitle} value={stat(visible.length)} icon={ClipboardList} tone="blue" />
                <StatCard title="Total Qty / MOQ" value={stat(totalQty.toLocaleString())} icon={Package} tone="violet" />
                <StatCard title="Sourcing Pending" value={stat(pendingSourcing)} icon={Clock} tone="amber" />
                <StatCard title="Past Buyer Deadline" value={stat(overdue)} icon={TriangleAlert} tone="red" />
            </StatGrid>

            <OrderTable
                title={tab.tableTitle}
                description={tab.tableDescription}
                emptyTitle={tab.emptyTitle}
                emptyDescription={tab.emptyDescription}
                tabs={tabs}
                activeTab={tab.value}
                onTabChange={changeTab}
                orders={visible}
                isLoading={isLoading}
                deletingId={deletingId}
                onView={(order) => navigate(`/order/${order.id}`)}
                onEdit={(id) => navigate(`/order/${id}/edit`)}
                onSourcing={canUpdate ? (order) => navigate(`/order/${order.id}/sourcing`) : undefined}
                onCosting={canUpdate ? (order) => navigate(`/order/${order.id}/costing`) : undefined}
                onRequestDelete={setOrderToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
                onRequestApprove={canApprove ? setOrderToApprove : undefined}
                approvingId={approvingId}
                onRequestEmailSuppliers={
                    canEmailSuppliers ? (order) => navigate(`/order/${order.id}/email-suppliers`) : undefined
                }
            />

            <AlertDialog
                open={Boolean(orderToApprove)}
                onOpenChange={(open) => !open && approvingId === null && setOrderToApprove(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Approve order?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Approve the order for{' '}
                            <strong>
                                {orderToApprove?.customer?.name}, style {orderToApprove?.style}
                            </strong>
                            ? It will move to the Approved tab.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={approvingId !== null}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                            disabled={approvingId !== null}
                            onClick={(event) => {
                                // Keep the dialog open until the request finishes.
                                event.preventDefault();
                                handleConfirmApprove();
                            }}
                        >
                            {approvingId !== null ? 'Approving...' : 'Approve'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={Boolean(orderToDelete)}
                onOpenChange={(open) => !open && setOrderToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete order?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete the order for{' '}
                            <strong>
                                {orderToDelete?.customer?.name}, style {orderToDelete?.style}
                            </strong>
                            ? This action cannot be undone.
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
