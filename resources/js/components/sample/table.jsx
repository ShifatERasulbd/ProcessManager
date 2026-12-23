import { FlaskConical, Lock, MoreHorizontal, Pencil, Plus, SlidersHorizontal, Trash2 } from 'lucide-react';

import { StagePill } from '@/components/ieTechnical/ieTechnicalOptions';
import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { SHEET_FILTERS, devSampleLabel, orderSampleStage } from '@/components/sample/sampleOptions';
import { formatAddedOn } from '@/components/supplier/table';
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

// The sample columns are salmon, as on the sheet.
const SAMPLE_HEAD_CLASS = 'bg-orange-100/80 text-slate-700 whitespace-normal';

const Blank = () => <span className="text-slate-300">—</span>;

/** Where the order's CAD entry stands: fabric consumption received (with who saved it, when), still waiting, or no entry. */
function CadCell({ cad }) {
    if (!cad) {
        return (
            <StatusPill tone="slate" className="normal-case">
                No CAD entry
            </StatusPill>
        );
    }

    return (
        <>
            <StatusPill tone={cad.complete ? 'emerald' : 'amber'} className="normal-case">
                {cad.complete ? 'Fab cons received' : 'Waiting for fab cons'}
            </StatusPill>
            <p className="mt-1 text-xs whitespace-normal text-slate-400">
                {formatAddedOn(cad.updated_at)}
                {cad.editor?.name && ` · ${cad.editor.name}`}
            </p>
        </>
    );
}

/**
 * The sample sheet: one row per order (each with `cad` and `sample`, null
 * until entered), with where its CAD entry stands and the sample columns.
 * The page owns the search, filter and paging so its stat cards can set the filter.
 */
export default function SampleTable({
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
    onAdd,
    onEdit,
    onRequestDelete,
    onOpenOrder,
}) {
    // Each submitted sample says whether this user may change it (`can_edit`): its order's merchandiser or a super admin.
    const showActionColumn = canCreate || orders.some((order) => order.sample);
    const columnCount = 7 + Number(showActionColumn);
    const { page, setPage, total, totalPages, pageSize } = pagination;

    return (
        <Panel
            icon={FlaskConical}
            title="Sample Sheet"
            description="Every order comes here the day the merchandiser creates it, the latest first. No need to wait for IE or CAD."
            actions={
                <>
                    <SearchInput
                        className="sm:w-64"
                        value={search}
                        onChange={(event) => onSearchChange(event.target.value)}
                        placeholder="Search customer, style, item..."
                    />
                    <Select value={filter} onValueChange={onFilterChange}>
                        <SelectTrigger className="w-full rounded-xl border-slate-200 bg-white data-[size=default]:h-10 sm:w-[190px]">
                            <SlidersHorizontal className="text-slate-400" />
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All orders</SelectItem>
                            {SHEET_FILTERS.map((option) => (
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
                        <TableHead className="min-w-[130px] text-slate-700">CAD</TableHead>
                        <TableHead className={`${SAMPLE_HEAD_CLASS} min-w-[110px] text-center`}>Dev Sample Requirement (Pcs)</TableHead>
                        <TableHead className={`${SAMPLE_HEAD_CLASS} min-w-[120px] text-center`}>Sample Submission Requested Date</TableHead>
                        <TableHead className={`${SAMPLE_HEAD_CLASS} min-w-[110px] text-center`}>Sample Submission Date</TableHead>
                        <TableHead className={`${SAMPLE_HEAD_CLASS} min-w-[130px] text-center`}>Delay or Advance</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading the sample sheet...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={FlaskConical}
                                    title={orders.length === 0 ? 'No orders yet' : 'No orders found'}
                                    description={
                                        orders.length === 0
                                            ? 'Orders come here as soon as the merchandiser creates them.'
                                            : 'Try changing your search or filter.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((order, index) => {
                            const sample = order.sample;
                            const orderName = `${order.customer?.name ?? 'Order'} · Style ${order.style ?? ''}`;

                            return (
                                <TableRow key={order.id} className="border-slate-100 align-top hover:bg-blue-50/40">
                                    <TableCell className="pt-4 pl-6 font-medium text-slate-500">
                                        {(page - 1) * pageSize + index + 1}
                                    </TableCell>
                                    <TableCell className="py-3.5">
                                        <button
                                            type="button"
                                            onClick={() => onOpenOrder?.(order.id)}
                                            className="text-left font-medium text-slate-900 hover:text-blue-600 hover:underline"
                                            title="Open the order"
                                        >
                                            {order?.customer?.name}
                                        </button>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Style {order?.style} · {order?.item_name}
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">{order?.buying_office?.name}</p>
                                    </TableCell>
                                    <TableCell className="py-3.5">
                                        <CadCell cad={order.cad} />
                                    </TableCell>
                                    <TableCell className="pt-4 text-center font-medium text-slate-800">
                                        {!sample ? (
                                            <StatusPill tone="amber" className="normal-case">
                                                Waiting for sample
                                            </StatusPill>
                                        ) : sample.dev_sample_required ? (
                                            devSampleLabel(sample)
                                        ) : (
                                            <span className="text-slate-500">No</span>
                                        )}
                                    </TableCell>
                                    <TableCell className="pt-4 text-center font-medium text-slate-800">
                                        {order.sample_requested_date ? formatOrderDate(order.sample_requested_date) : <Blank />}
                                    </TableCell>
                                    <TableCell className="pt-4 text-center text-blue-700">
                                        {sample?.submission_date ? formatOrderDate(sample.submission_date) : <Blank />}
                                        {sample && (
                                            <p className="mt-1 text-xs whitespace-normal text-slate-400">
                                                Saved {formatAddedOn(sample.updated_at)}
                                                {sample.editor?.name && ` by ${sample.editor.name}`}
                                            </p>
                                        )}
                                    </TableCell>
                                    <TableCell className="pt-3.5 text-center">
                                        {orderSampleStage(order) ? (
                                            <div title={`Against the ${order.sample_deadline_days}-day deadline`}>
                                                <StagePill status={orderSampleStage(order)} />
                                                <p className="mt-1 text-xs text-slate-400">
                                                    {order.sample_deadline_days} day{Number(order.sample_deadline_days) === 1 ? '' : 's'} deadline
                                                </p>
                                            </div>
                                        ) : (
                                            <Blank />
                                        )}
                                    </TableCell>
                                    {showActionColumn && (
                                        <TableCell className="pt-3 pr-6 text-right">
                                            {!sample ? (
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
                                            ) : !sample.can_edit ? (
                                                <span
                                                    className="inline-flex items-center gap-1 text-xs text-slate-400"
                                                    title="Submitted: only the merchandiser who created the order or a super admin can change it."
                                                >
                                                    <Lock className="h-3.5 w-3.5" /> Locked
                                                </span>
                                            ) : (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger asChild>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                                aria-label={`Actions for ${orderName}`}
                                                                disabled={deletingId === sample.id}
                                                            >
                                                                <MoreHorizontal />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end" className="rounded-xl">
                                                            <DropdownMenuItem onClick={() => onEdit?.(sample.id)}>
                                                                <Pencil className="mr-2 h-4 w-4" /> Edit entry
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                className="text-red-600 focus:text-red-600"
                                                                onClick={() => onRequestDelete?.(order)}
                                                            >
                                                                <Trash2 className="mr-2 h-4 w-4" /> Delete entry
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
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
