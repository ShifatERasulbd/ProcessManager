import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CircleCheck, CircleDashed, Plus, Tags, Truck } from 'lucide-react';
import { toast } from 'sonner';

import SupplierCategoryTable from '@/components/supplierCategory/table';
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

import { deleteSupplierCategory, fetchSupplierCategories } from './api';

export default function SupplierCategories() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [categories, setCategories] = useState([]);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [deletingId, setDeletingId] = useState(null);
    const [categoryToDelete, setCategoryToDelete] = useState(null);
    const canCreate = can('create-supplier-categories');
    const canUpdate = can('update-supplier-categories');
    const canDelete = can('delete-supplier-categories');

    useEffect(() => {
        setPageTitle('Supplier Categories');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function loadCategories() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchSupplierCategories();
                if (!ignore) {
                    setCategories(data);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load supplier categories.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        loadCategories();

        return () => {
            ignore = true;
        };
    }, []);

    const handleConfirmDelete = async () => {
        if (!categoryToDelete) {
            return;
        }

        const id = categoryToDelete.id;
        setDeletingId(id);
        setErrorMessage('');

        try {
            await deleteSupplierCategory(id);
            setCategories((previous) => previous.filter((category) => category.id !== id));
            toast.success('Supplier category deleted successfully.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            const message = error.message || 'Failed to delete supplier category.';
            setErrorMessage(message);
            toast.error(message, {
                style: { color: '#dc2626' },
            });
        } finally {
            setCategoryToDelete(null);
            setDeletingId(null);
        }
    };

    const inUse = categories.filter((category) => category.suppliers_count > 0).length;
    const categorized = categories.reduce((sum, category) => sum + Number(category.suppliers_count || 0), 0);
    const stat = (value) => (isLoading ? '—' : value);

    // Suppliers keep their category, so one that is in use cannot be deleted.
    const blockingSuppliers = categoryToDelete?.suppliers_count ?? 0;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Supplier Management"
                title="Supplier Categories"
                description="Manage the categories suppliers are grouped into."
                actions={
                    canCreate && (
                        <PrimaryButton onClick={() => navigate('/supplier-category/add')}>
                            <Plus /> Add Category
                        </PrimaryButton>
                    )
                }
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Categories" value={stat(categories.length)} icon={Tags} tone="blue" />
                <StatCard title="In Use" value={stat(inUse)} icon={CircleCheck} tone="emerald" />
                <StatCard title="Unused" value={stat(categories.length - inUse)} icon={CircleDashed} tone="amber" />
                <StatCard title="Suppliers Categorized" value={stat(categorized.toLocaleString())} icon={Truck} tone="violet" />
            </StatGrid>

            <SupplierCategoryTable
                categories={categories}
                isLoading={isLoading}
                deletingId={deletingId}
                onEdit={(id) => navigate(`/supplier-category/${id}/edit`)}
                onRequestDelete={setCategoryToDelete}
                canUpdate={canUpdate}
                canDelete={canDelete}
            />

            <AlertDialog open={Boolean(categoryToDelete)} onOpenChange={(open) => !open && setCategoryToDelete(null)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>{blockingSuppliers > 0 ? 'Category in use' : 'Delete category?'}</AlertDialogTitle>
                        <AlertDialogDescription>
                            {blockingSuppliers > 0 ? (
                                <>
                                    <strong>{categoryToDelete?.name}</strong> is used by{' '}
                                    {blockingSuppliers === 1 ? '1 supplier' : `${blockingSuppliers} suppliers`}, so it cannot be
                                    deleted. Move {blockingSuppliers === 1 ? 'that supplier' : 'those suppliers'} to another
                                    category first.
                                </>
                            ) : (
                                <>
                                    Are you sure you want to delete <strong>{categoryToDelete?.name}</strong>? This action cannot
                                    be undone.
                                </>
                            )}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={deletingId !== null}>
                            {blockingSuppliers > 0 ? 'Close' : 'Cancel'}
                        </AlertDialogCancel>
                        {blockingSuppliers === 0 && (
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
