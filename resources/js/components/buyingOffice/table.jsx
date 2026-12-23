import { MoreHorizontal, Pencil, Store, Trash2 } from 'lucide-react';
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

// What the search box looks in.
const SEARCHED_FIELDS = ['name', 'contact_person', 'contact_designation', 'email', 'phone', 'address'];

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

export default function BuyingOfficeTable({
    buyingOffices = [],
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 7 : 6;

    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const filtered = query
        ? buyingOffices.filter((buyingOffice) =>
              SEARCHED_FIELDS.some((field) => String(buyingOffice[field] ?? '').toLowerCase().includes(query)),
          )
        : buyingOffices;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Store}
            title="All Buying Offices"
            description="The buying offices orders are placed through, in name order."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search name, contact, address..."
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
                        itemLabel="buying offices"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Buying Office</TableHead>
                        <TableHead className="text-slate-700">Contact Person</TableHead>
                        <TableHead className="text-slate-700">Address</TableHead>
                        <TableHead className="text-slate-700">Added By</TableHead>
                        <TableHead className="text-slate-700">Added On</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading buying offices...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Store}
                                    title={buyingOffices.length === 0 ? 'No buying offices yet' : 'No buying offices found'}
                                    description={
                                        buyingOffices.length === 0
                                            ? 'Add the first buying office, or add one from the order form.'
                                            : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((buyingOffice, index) => (
                            <TableRow key={buyingOffice.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <InitialsAvatar name={buyingOffice.name} />
                                        <span className="font-medium text-slate-900">{buyingOffice.name}</span>
                                    </div>
                                </TableCell>
                                <TableCell className="max-w-56 text-slate-600">
                                    {buyingOffice.contact_person || buyingOffice.contact_designation || buyingOffice.email || buyingOffice.phone ? (
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-slate-800">{buyingOffice.contact_person || '—'}</p>
                                            {buyingOffice.contact_designation && (
                                                <p className="truncate text-xs text-slate-500">{buyingOffice.contact_designation}</p>
                                            )}
                                            {buyingOffice.email && (
                                                <a href={`mailto:${buyingOffice.email}`} className="block truncate text-xs text-blue-600 hover:underline">
                                                    {buyingOffice.email}
                                                </a>
                                            )}
                                            {buyingOffice.phone && <p className="truncate text-xs text-slate-500">{buyingOffice.phone}</p>}
                                        </div>
                                    ) : (
                                        '—'
                                    )}
                                </TableCell>
                                <TableCell className="max-w-64 text-slate-600">
                                    {buyingOffice.address ? (
                                        <p className="line-clamp-2 whitespace-pre-line text-sm" title={buyingOffice.address}>
                                            {buyingOffice.address}
                                        </p>
                                    ) : (
                                        '—'
                                    )}
                                </TableCell>
                                <TableCell className="text-slate-600">{buyingOffice.creator?.name || '—'}</TableCell>
                                <TableCell className="text-slate-600">{formatAddedOn(buyingOffice.created_at)}</TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${buyingOffice.name}`}
                                                    disabled={deletingId === buyingOffice.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(buyingOffice.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit buying office
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(buyingOffice)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete buying office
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
