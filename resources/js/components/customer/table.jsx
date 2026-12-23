import { MoreHorizontal, Pencil, Users, Trash2 } from 'lucide-react';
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

export default function CustomerTable({
    customers = [],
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
    const filtered = query
        ? customers.filter((customer) => customer.name.toLowerCase().includes(query))
        : customers;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Users}
            title="All Customers"
            description="Every customer that orders are placed for, in name order."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search customers..."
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
                        itemLabel="customers"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Customer</TableHead>
                       
                        <TableHead className="text-slate-700">Added By</TableHead>
                        <TableHead className="text-slate-700">Added On</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading customers...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Users}
                                    title={customers.length === 0 ? 'No customers yet' : 'No customers found'}
                                    description={
                                        customers.length === 0
                                            ? 'Add the first customer, or add one from the order form.'
                                            : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((customer, index) => (
                            <TableRow key={customer.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <InitialsAvatar name={customer.name} />
                                        <span className="font-medium text-slate-900">{customer.name}</span>
                                    </div>
                                </TableCell>
                                
                                <TableCell className="text-slate-600">{customer.creator?.name || '—'}</TableCell>
                                <TableCell className="text-slate-600">{formatAddedOn(customer.created_at)}</TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${customer.name}`}
                                                    disabled={deletingId === customer.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(customer.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit customer
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(customer)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete customer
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
