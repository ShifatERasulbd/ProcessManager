import { Factory, MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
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

/** The list shows only each mill's name; its contact details are on the edit page. */
export default function FabricMillTable({
    mills = [],
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 3 : 2;

    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const filtered = query
        ? mills.filter((mill) => (mill.name || '').toLowerCase().includes(query))
        : mills;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Factory}
            title="All Fabric Mills"
            description="Every fabric mill, in name order. An order's Fabric Mill Name picks from this list."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search fabric mills..."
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
                        itemLabel="fabric mills"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Fabric Mill</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading fabric mills...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Factory}
                                    title={mills.length === 0 ? 'No fabric mills yet' : 'No fabric mills found'}
                                    description={
                                        mills.length === 0
                                            ? 'Add the first fabric mill. Merchandisers can then pick it as an order\'s Fabric Mill Name.'
                                            : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((mill, index) => (
                            <TableRow key={mill.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <InitialsAvatar name={mill.name} />
                                        <p className="min-w-0 truncate font-medium text-slate-900">{mill.name}</p>
                                    </div>
                                </TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${mill.name}`}
                                                    disabled={deletingId === mill.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(mill.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit fabric mill
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(mill)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete fabric mill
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
