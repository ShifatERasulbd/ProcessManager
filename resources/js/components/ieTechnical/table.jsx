import { Pencil, Ruler, SlidersHorizontal } from 'lucide-react';

import {
    PROCEDURE_FILTERS,
    StagePill,
    deadlineOf,
    formatCm,
    formatSmv,
    ieStatus,
} from '@/components/ieTechnical/ieTechnicalOptions';
import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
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

/**
 * The IE Technical sheet: one row per order with its IE (SMV & CM),
 * and authorization columns. The page owns the
 * search, filter and paging so its stat cards can set the filter.
 */
export default function IeTechnicalTable({
    orders = [],
    rows = [],
    defaultDays,
    isLoading,
    search,
    onSearchChange,
    filter,
    onFilterChange,
    pagination,
    canUpdate = false,
    onEdit,
}) {
    const columnCount = 7 + Number(canUpdate);
    const { page, setPage, total, totalPages, pageSize } = pagination;

    return (
        <Panel
            icon={Ruler}
            title="SMV & CM"
            description={`Every order, newest inquiry first. SMV & CM are requested from IE when the order is created; IE has the order's deadline to answer (${defaultDays} days unless the Deadline page sets another).`}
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
                            {PROCEDURE_FILTERS.map((option) => (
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
                        <TableHead className="text-slate-700">Customer / Style</TableHead>
                        <TableHead className="text-slate-700">IE (SMV & CM)</TableHead>
                        <TableHead className="text-slate-700">Delay / Advance</TableHead>
                        <TableHead className="text-right text-slate-700">SMV</TableHead>
                        <TableHead className="text-right text-slate-700">CM</TableHead>
                        <TableHead className="text-slate-700">Authorization</TableHead>
                        {canUpdate && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading orders...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Ruler}
                                    title={orders.length === 0 ? 'No orders yet' : 'No orders found'}
                                    description={
                                        orders.length === 0
                                            ? 'Orders appear here as soon as they are created.'
                                            : 'Try changing your search or filter.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((order, index) => {
                            const record = order.ie_technical;

                            return (
                                <TableRow key={order.id} className="border-slate-100 hover:bg-blue-50/40">
                                    <TableCell className="pl-6 font-medium text-slate-500">
                                        {(page - 1) * pageSize + index + 1}
                                    </TableCell>
                                    <TableCell className="py-3.5">
                                        <p className="font-medium text-slate-900">{order.customer?.name}</p>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Style {order.style} · {order.item_name}
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">{order.buying_office?.name}</p>
                                    </TableCell>
                                    <TableCell>
                                        <DatePair requested={record?.ie_request_date} received={record?.ie_receive_date} />
                                    </TableCell>
                                    <TableCell>
                                        <StageCell record={record} defaultDays={defaultDays} />
                                    </TableCell>
                                    <TableCell className="text-right font-semibold text-slate-900">{formatSmv(record?.smv)}</TableCell>
                                    <TableCell className="text-right font-semibold text-slate-900">{formatCm(record?.cm)}</TableCell>
                                    <TableCell>
                                        {record?.authorized_on ? (
                                            <>
                                                <StatusPill tone="emerald" className="normal-case">
                                                    {formatOrderDate(record.authorized_on)}
                                                </StatusPill>
                                                {record.authorizer?.name && (
                                                    <p className="mt-1 text-xs text-slate-500">by {record.authorizer.name}</p>
                                                )}
                                                {record.signature_url && (
                                                    <img
                                                        src={record.signature_url}
                                                        alt={`Signature of ${record.authorizer?.name || 'the authorizer'}`}
                                                        className="mt-1 h-8 max-w-[120px] object-contain"
                                                        loading="lazy"
                                                    />
                                                )}
                                            </>
                                        ) : (
                                            <span className="text-xs text-slate-400">Pending</span>
                                        )}
                                    </TableCell>
                                    {canUpdate && (
                                        <TableCell className="pr-6 text-right">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                onClick={() => onEdit(order)}
                                                aria-label={`Update IE Technical for ${order.customer?.name} style ${order.style}`}
                                                title="Update"
                                            >
                                                <Pencil />
                                            </Button>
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

/** The delay or advance over the order's deadline, as in the sheet ("3 days deadline"). */
function StageCell({ record, defaultDays }) {
    const days = deadlineOf(record, defaultDays);

    return (
        <>
            <StagePill status={ieStatus(record, defaultDays)} />
            <p className="mt-1 text-xs text-slate-400">
                {days} day{days === 1 ? '' : 's'} deadline
            </p>
        </>
    );
}

/** The request date over the receive date, or "—" when neither is in. */
function DatePair({ requested, received }) {
    if (!requested && !received) {
        return <span className="text-slate-400">—</span>;
    }

    return (
        <div className="space-y-0.5 text-xs">
            <p className="text-slate-600">
                <span className="inline-block w-16 text-slate-400">Requested</span>
                {requested ? formatOrderDate(requested) : '—'}
            </p>
            <p className="text-slate-600">
                <span className="inline-block w-16 text-slate-400">Received</span>
                {received ? formatOrderDate(received) : <span className="text-slate-400">Pending</span>}
            </p>
        </div>
    );
}
