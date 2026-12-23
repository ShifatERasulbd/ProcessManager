import { DraftingCompass, MoreHorizontal, Pencil, Plus, SlidersHorizontal, Trash2 } from 'lucide-react';

import { CAD_FILTERS, cadDeadline, cadStatus, cadStatusInfo, formatConsumption } from '@/components/cad/cadOptions';
import { StagePill, localDate } from '@/components/ieTechnical/ieTechnicalOptions';
import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

// CAD's columns are peach, as on the costing sheet.
const CAD_HEAD_CLASS = 'bg-orange-100/60 text-center whitespace-normal text-slate-700';

const Blank = () => <span className="font-normal text-slate-300">—</span>;

/**
 * The CAD sheet: one row per order, from the day it is created, as on the
 * costing sheet: the request to CAD (Fab Cons, the day the order was created,
 * with where IE stands, though CAD need not wait for it), when CAD's
 * fabric consumption was received, the delay or advance against the deadline,
 * and the consumption (blank until CAD gives it). The page owns the search,
 * filter and paging so its stat cards can set the filter.
 */
export default function CadTable({
    orders = [],
    rows = [],
    isLoading,
    search,
    onSearchChange,
    filter,
    onFilterChange,
    pagination,
    deletingId,
    canCreate = false,
    canUpdate = false,
    canDelete = false,
    onAdd,
    onEdit,
    onRequestDelete,
    onOpenOrder,
}) {
    const showActionColumn = canCreate || canUpdate || canDelete;
    const columnCount = 6 + Number(showActionColumn);
    const { page, setPage, total, totalPages, pageSize } = pagination;

    return (
        <Panel
            icon={DraftingCompass}
            title="CAD Sheet"
            description="Every order comes here the day the merchandiser creates it, the latest first. No need to wait for IE."
            actions={
                <>
                    <SearchInput
                        className="sm:w-64"
                        value={search}
                        onChange={(event) => onSearchChange(event.target.value)}
                        placeholder="Search customer, style, item..."
                    />
                    <Select value={filter} onValueChange={onFilterChange}>
                        <SelectTrigger className="w-full rounded-xl border-slate-200 bg-white data-[size=default]:h-10 sm:w-[180px]">
                            <SlidersHorizontal className="text-slate-400" />
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All orders</SelectItem>
                            {CAD_FILTERS.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </>
            }
            footer={
                !isLoading && total > 0 && (
                    <TablePagination
                        page={page}
                        totalPages={totalPages}
                        total={total}
                        pageSize={pageSize}
                        onPageChange={setPage}
                        itemLabel="orders"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="min-w-[200px] text-slate-700">Customer / Style</TableHead>
                        <TableHead className={`${CAD_HEAD_CLASS} min-w-[150px]`}>Requested Date</TableHead>
                        <TableHead className={`${CAD_HEAD_CLASS} min-w-[150px]`}>Received Date</TableHead>
                        <TableHead className={`${CAD_HEAD_CLASS} min-w-[140px]`}>Delay or Advance</TableHead>
                        <TableHead className={`${CAD_HEAD_CLASS} min-w-[140px]`}>Fabric Consumption</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading the CAD sheet...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={DraftingCompass}
                                    title={orders.length === 0 ? 'No orders yet' : 'No orders found'}
                                    description={
                                        orders.length === 0
                                            ? 'Orders appear here as soon as the merchandiser creates them.'
                                            : 'Try changing your search or filter.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((order, index) => {
                            const entry = order.cad_entry;
                            const status = cadStatusInfo(cadStatus(entry));
                            const deadline = cadDeadline(order);
                            const orderName = `${order.customer?.name ?? 'Order'} · Style ${order.style}`;

                            return (
                                <TableRow key={order.id} className="border-slate-100 hover:bg-blue-50/40">
                                    <TableCell className="pl-6 font-medium text-slate-500">
                                        {(page - 1) * pageSize + index + 1}
                                    </TableCell>
                                    <TableCell className="py-3.5">
                                        <button
                                            type="button"
                                            onClick={() => onOpenOrder?.(order.id)}
                                            className="text-left font-medium text-slate-900 hover:text-blue-600 hover:underline"
                                            title="Open the order"
                                        >
                                            {order.customer?.name}
                                        </button>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Style {order.style} · {order.item_name}
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">{order.buying_office?.name}</p>
                                    </TableCell>
                                    <TableCell className="text-center">
                                        {order.cad_requested_on ? (
                                            <span className="font-medium text-slate-800">{formatOrderDate(order.cad_requested_on)}</span>
                                        ) : (
                                            <Blank />
                                        )}
                                        {/* Where IE stands, for reference: CAD need not wait for it. */}
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            {order.ie_authorized_on
                                                ? `IE authorized ${formatOrderDate(order.ie_authorized_on)}${order.ie_authorized_by?.name ? ` · ${order.ie_authorized_by.name}` : ''}`
                                                : 'IE not authorized yet'}
                                        </p>
                                    </TableCell>
                                    <TableCell className="text-center">
                                        {entry?.completed_at ? (
                                            <>
                                                <span className="font-medium text-slate-800">{formatOrderDate(localDate(entry.completed_at))}</span>
                                                {entry.editor?.name && <p className="mt-0.5 text-xs text-slate-500">{entry.editor.name}</p>}
                                            </>
                                        ) : (
                                            <StatusPill tone={status.tone} className="normal-case">
                                                {status.label}
                                            </StatusPill>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-center">
                                        {deadline ? (
                                            <div title={`Due ${formatOrderDate(deadline.due)}`}>
                                                <StagePill status={deadline.status} />
                                                <p className="mt-1 text-xs text-slate-400">
                                                    {deadline.days} day{deadline.days === 1 ? '' : 's'} deadline
                                                </p>
                                            </div>
                                        ) : (
                                            <Blank />
                                        )}
                                    </TableCell>
                                    <TableCell className="text-center font-semibold tabular-nums text-slate-800">
                                        {cadStatus(entry) === 'complete' ? (
                                            formatConsumption(entry.fabric_consumption, entry.fabric_consumption_unit)
                                        ) : (
                                            <Blank />
                                        )}
                                    </TableCell>
                                    {showActionColumn && (
                                        <TableCell className="pr-6 text-right">
                                            {!entry ? (
                                                canCreate && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        className="rounded-lg border-blue-200 text-blue-700 hover:bg-blue-50 hover:text-blue-800"
                                                        onClick={() => onAdd?.(order.id)}
                                                    >
                                                        <Plus /> Add
                                                    </Button>
                                                )
                                            ) : (
                                                (canUpdate || canDelete) && (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                                aria-label={`Actions for ${orderName}`}
                                                                disabled={deletingId === entry.id}
                                                            >
                                                                <MoreHorizontal />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end" className="rounded-xl">
                                                            {canUpdate && (
                                                                <DropdownMenuItem onClick={() => onEdit?.(entry.id)}>
                                                                    <Pencil className="mr-2 h-4 w-4" /> Edit entry
                                                                </DropdownMenuItem>
                                                            )}
                                                            {canDelete && (
                                                                <DropdownMenuItem
                                                                    className="text-red-600 focus:text-red-600"
                                                                    onClick={() => onRequestDelete?.(order)}
                                                                >
                                                                    <Trash2 className="mr-2 h-4 w-4" /> Delete entry
                                                                </DropdownMenuItem>
                                                            )}
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                )
                                            )}
                                        </TableCell>
                                    )}
                                </TableRow>
                            );
                        })}
                </TableBody>
            </Table>
        </Panel>
    );
}
