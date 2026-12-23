import { MoreHorizontal, Pencil, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, InitialsAvatar, Panel, SearchInput, TablePagination } from '@/components/layout/page';
import { formatAddedOn } from '@/components/supplier/table';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { usePagination } from '@/hooks/use-pagination';

export default function SupplierCategoryTable({
    categories = [],
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 6 : 5;

    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const filtered = query ? categories.filter((category) => category.name.toLowerCase().includes(query)) : categories;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Tags}
            title="All Supplier Categories"
            description="The categories suppliers are grouped into, in name order."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search categories..."
                />
            }
            footer={
                !isLoading && total > 0 && (
                    <TablePagination
                        page={page}
                        totalPages={totalPages}
                        total={total}
                        pageSize={pageSize}
                        onPageChange={setPage}
                        itemLabel="categories"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Category</TableHead>
                        <TableHead className="text-slate-700">Suppliers</TableHead>
                        <TableHead className="text-slate-700">Added By</TableHead>
                        <TableHead className="text-slate-700">Added On</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading categories...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Tags}
                                    title={categories.length === 0 ? 'No categories yet' : 'No categories found'}
                                    description={
                                        categories.length === 0
                                            ? 'Add the first category, or add one from the supplier form.'
                                            : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((category, index) => (
                            <TableRow key={category.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <InitialsAvatar name={category.name} />
                                        <span className="font-medium text-slate-900">{category.name}</span>
                                    </div>
                                </TableCell>
                                <TableCell className="text-slate-600">
                                    {category.suppliers_count > 0 ? (
                                        <span className="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-100">
                                            {category.suppliers_count === 1 ? '1 supplier' : `${category.suppliers_count} suppliers`}
                                        </span>
                                    ) : (
                                        <span className="text-slate-400">Unused</span>
                                    )}
                                </TableCell>
                                <TableCell className="text-slate-600">{category.creator?.name || '—'}</TableCell>
                                <TableCell className="text-slate-600">{formatAddedOn(category.created_at)}</TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${category.name}`}
                                                    disabled={deletingId === category.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(category.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit category
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(category)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete category
                                                    </DropdownMenuItem>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                </TableBody>
            </Table>
        </Panel>
    );
}
