import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { UserCheck, UserX, ClipboardList, Plus, Users } from 'lucide-react';
import { toast } from 'sonner';

import CustomerTable from '@/components/customer/table';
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

import { deleteCustomer, fetchCustomers } from './api';

export default function Customers() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [customers, setCustomers] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [customerToDelete, setCustomerToDelete] = useState(null);
    const canCreate = can('create-customers');
    const canUpdate = can('update-customers');
    const canDelete = can('delete-customers');

    useEffect(() => {
        setPageTitle('Customers');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadCustomers() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchCustomers();
                if (!ignore) {
                    setCustomers(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load customers.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadCustomers();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!customerToDelete) {
            return;
        }

        const id = customerToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteCustomer(id);
            setCustomers((previous) => previous.filter((customer) => customer.id !== id));
            toast.success('Customer deleted successfully.', {
                style: { color: '#16a34a' },
            });
            setCustomerToDelete(null);
        } catch (error) {
            const message = error.message || 'Failed to delete customer.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
            setCustomerToDelete(null);
        } finally {
            setDeletingId(null);
        }
    };

    const inUse = customers.filter((customer) => customer.orders_count > 0).length;
    const totalOrders = customers.reduce((sum, customer) => sum + Number(customer.orders_count || 0), 0);
    const stat = (value) => (isLoading ? '—' : value);

    // Orders keep their customer, so one that is in use cannot be deleted.
    const blockingOrders = customerToDelete?.orders_count ?? 0;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Customer Management"
                title="Customers"
                description="Manage the customers that orders are placed for."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/customer/add')}>
                            <Plus /> Add Customer
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Customers" value={stat(customers.length)} icon={Users} tone="blue" />
                <StatCard title="In Use" value={stat(inUse)} icon={UserCheck} tone="emerald" />
                <StatCard title="Unused" value={stat(customers.length - inUse)} icon={UserX} tone="amber" />
                <StatCard title="Total Orders" value={stat(totalOrders.toLocaleString())} icon={ClipboardList} tone="violet" />
            </StatGrid>

            <CustomerTable
                customers={customers}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/customer/${id}/edit`)}
                onRequestDelete={setCustomerToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog
                open={Boolean(customerToDelete)}
                onOpenChange={(open) => !open && setCustomerToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            {blockingOrders > 0 ? 'Customer in use' : 'Delete customer?'}
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {blockingOrders > 0 ? (
                                <>
                                    <strong>{customerToDelete?.name}</strong> is used on{' '}
                                    {blockingOrders === 1 ? '1 order' : `${blockingOrders} orders`}, so it cannot be deleted.
                                    Move {blockingOrders === 1 ? 'that order' : 'those orders'} to another customer first.
                                </>
                            ) : (
                                <>
                                    Are you sure you want to delete <strong>{customerToDelete?.name}</strong>? This action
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
