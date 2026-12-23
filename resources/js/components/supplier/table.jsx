import { MoreHorizontal, Pencil, Trash2, Truck } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, InitialsAvatar, Panel, SearchInput, TablePagination } from '@/components/layout/page';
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

export function formatAddedOn(value) {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

const SEARCHED_FIELDS = ['name', 'contact_person', 'email', 'phone'];

export default function SupplierTable({
    suppliers = [],
    title = 'All Suppliers',
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 8 : 7;

    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const filtered = query
        ? suppliers.filter((supplier) =>
              [...SEARCHED_FIELDS.map((field) => supplier[field]), supplier.category?.name].some((value) =>
                  (value || '').toLowerCase().includes(query),
              ),
          )
        : suppliers;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Truck}
            title={title}
            description="Every supplier, in name order."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search suppliers..."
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
                        itemLabel="suppliers"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Supplier</TableHead>
                        <TableHead className="text-slate-700">Category</TableHead>
                        <TableHead className="text-slate-700">Email</TableHead>
                        <TableHead className="text-slate-700">Phone</TableHead>
                        <TableHead className="text-slate-700">Added By</TableHead>
                        <TableHead className="text-slate-700">Added On</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading suppliers...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Truck}
                                    title={suppliers.length === 0 ? 'No suppliers yet' : 'No suppliers found'}
                                    description={
                                        suppliers.length === 0 ? 'Add the first supplier.' : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((supplier, index) => (
                            <TableRow key={supplier.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <InitialsAvatar name={supplier.name} />
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-slate-900">{supplier.name}</p>
                                            {supplier.contact_person && (
                                                <p className="truncate text-xs text-slate-500">{supplier.contact_person}</p>
                                            )}
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell className="text-slate-600">
                                    {supplier.category ? (
                                        <span className="inline-flex max-w-48 items-center rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-100">
                                            <span className="truncate">{supplier.category.name}</span>
                                        </span>
                                    ) : (
                                        '—'
                                    )}
                                </TableCell>
                                <TableCell className="text-slate-600">
                                    {supplier.email ? (
                                        <a href={`mailto:${supplier.email}`} className="hover:text-blue-600 hover:underline">
                                            {supplier.email}
                                        </a>
                                    ) : (
                                        '—'
                                    )}
                                </TableCell>
                                <TableCell className="text-slate-600">{supplier.phone || '—'}</TableCell>
                                <TableCell className="text-slate-600">{supplier.creator?.name || '—'}</TableCell>
                                <TableCell className="text-slate-600">{formatAddedOn(supplier.created_at)}</TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${supplier.name}`}
                                                    disabled={deletingId === supplier.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(supplier.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit supplier
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(supplier)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete supplier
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
