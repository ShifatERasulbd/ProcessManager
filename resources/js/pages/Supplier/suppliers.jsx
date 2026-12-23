import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { CalendarPlus, Mail, Phone, Plus, Truck, X } from 'lucide-react';
import { toast } from 'sonner';

import SupplierTable from '@/components/supplier/table';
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
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';

import { deleteSupplier, fetchSuppliers } from './api';

function addedThisMonth(supplier) {
    if (!supplier.created_at) {
        return false;
    }

    const added = new Date(supplier.created_at);
    const now = new Date();
    return added.getFullYear() === now.getFullYear() && added.getMonth() === now.getMonth();
}

/**
 * The supplier list. `?category=ID` (or `?category=none`) lists only the
 * suppliers of one category, or those without one, as the dashboard's
 * category cards open it.
 */
export default function Suppliers() {
    const navigate = useNavigate();
    const [searchParams, setSearchParams] = useSearchParams();
    const { setPageTitle, can } = useAppContext();
    const [suppliers, setSuppliers] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [supplierToDelete, setSupplierToDelete] = useState(null);
    const canCreate = can('create-suppliers');
    const canUpdate = can('update-suppliers');
    const canDelete = can('delete-suppliers');

    useEffect(() => {
        setPageTitle('Suppliers');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadSuppliers() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchSuppliers();
                if (!ignore) {
                    setSuppliers(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load suppliers.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadSuppliers();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!supplierToDelete) {
            return;
        }

        const id = supplierToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteSupplier(id);
            setSuppliers((previous) => previous.filter((supplier) => supplier.id !== id));
            toast.success('Supplier deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete supplier.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setSupplierToDelete(null);
            setDeletingId(null);
        }
    };

    const stat = (value) => (isLoading ? '—' : value);

    const categoryParam = searchParams.get('category');
    const inCategory = (supplier) =>
        categoryParam === 'none' ? !supplier.supplier_category_id : String(supplier.supplier_category_id ?? '') === categoryParam;
    const shown = categoryParam ? suppliers.filter(inCategory) : suppliers;
    const categoryName =
        categoryParam === 'none' ? null : (suppliers.find((supplier) => inCategory(supplier))?.category?.name ?? 'this category');

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Supplier Management"
                title="Suppliers"
                description="Manage suppliers and their contact details."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/supplier/add')}>
                            <Plus /> Add Supplier
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Suppliers" value={stat(suppliers.length)} icon={Truck} tone="blue" />
                <StatCard
                    title="With Email"
                    value={stat(suppliers.filter((supplier) => supplier.email).length)}
                    icon={Mail}
                    tone="emerald"
                />
                <StatCard
                    title="With Phone"
                    value={stat(suppliers.filter((supplier) => supplier.phone).length)}
                    icon={Phone}
                    tone="amber"
                />
                <StatCard
                    title="Added This Month"
                    value={stat(suppliers.filter(addedThisMonth).length)}
                    icon={CalendarPlus}
                    tone="violet"
                />
            </StatGrid>

            {categoryParam && !isLoading && (
                <InlineAlert tone="blue">
                    <span className="flex flex-wrap items-center gap-3">
                        <span>
                            {categoryParam === 'none'
                                ? `Showing the ${shown.length} ${shown.length === 1 ? 'supplier' : 'suppliers'} without a category.`
                                : `Showing the ${shown.length} ${shown.length === 1 ? 'supplier' : 'suppliers'} in the “${categoryName}” category.`}
                        </span>
                        <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={() => setSearchParams({}, { replace: true })}>
                            <X /> Show all suppliers
                        </Button>
                    </span>
                </InlineAlert>
            )}

            <SupplierTable
                suppliers={shown}
                title={categoryParam ? (categoryParam === 'none' ? 'Suppliers Without a Category' : `${categoryName} Suppliers`) : undefined}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/supplier/${id}/edit`)}
                onRequestDelete={setSupplierToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog
                open={Boolean(supplierToDelete)}
                onOpenChange={(open) => !open && setSupplierToDelete(null)}
            >
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete supplier?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete <strong>{supplierToDelete?.name}</strong>? This action cannot be
                            undone.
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
