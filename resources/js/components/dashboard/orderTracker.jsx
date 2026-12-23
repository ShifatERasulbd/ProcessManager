import { ListChecks, SlidersHorizontal } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';

import { formatConsumption } from '@/components/cad/cadOptions';
import { StagePill, formatCm, formatSmv, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';
import { EmptyState, InlineAlert, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { OrderStatusPill, buyerDeadlineStatus, departmentsWaiting, formatOrderDate, orderStatus } from '@/components/order/orderOptions';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { usePagination } from '@/hooks/use-pagination';
import { fetchOrderProgress } from '@/pages/Dashboard/api';

/**
 * Where each stage of an order stands, as the department sheets show it: a
 * countdown while it waits (due in, due today, overdue), then a delay, an
 * advance or on time once delivered. IE, CAD and the sample count their
 * deadline days from the day the order was created; the buyer deadline, the
 * day the buyer wants the costing by, counts down until the order is
 * approved. A department the user may not see is null.
 */
export function trackerStages(order) {
    const stage = (part, delivered) => (part ? stageStatus(part.requested, part[delivered], Number(part.deadline_days)) : null);

    return {
        deadline: buyerDeadlineStatus(order.buyer_deadline, order.approval === 'approved'),
        ie: stage(order.ie, 'received'),
        cad: stage(order.cad, 'received'),
        sample: stage(order.sample, 'submitted'),
    };
}

/** Whether any stage of the order is late: overdue, or delivered after its deadline. */
function isLate(order) {
    return Object.values(trackerStages(order)).some((status) => status?.late);
}

const FILTERS = [
    { value: 'all', label: 'All orders', test: () => true },
    { value: 'in_progress', label: 'In progress', test: (order) => orderStatus(order) === 'in_progress' },
    { value: 'pending', label: 'Pending approval', test: (order) => orderStatus(order) === 'pending' },
    { value: 'approved', label: 'Approved', test: (order) => orderStatus(order) === 'approved' },
    { value: 'late', label: 'Late or overdue', test: isLate },
];

function searchText(order) {
    return [order.customer, order.style, order.item_name, order.buying_office, order.merchandiser]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
}

const RELATIVE_UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

/** "3 hours ago", "yesterday", "just now". */
function timeAgo(value) {
    const seconds = Math.round((new Date(value).getTime() - Date.now()) / 1000);
    const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });

    for (const [unit, size] of RELATIVE_UNITS) {
        if (Math.abs(seconds) >= size) {
            return format.format(Math.round(seconds / size), unit);
        }
    }

    return 'just now';
}

const Small = ({ className = 'text-slate-500', children }) => <p className={`mt-1 text-xs whitespace-nowrap ${className}`}>{children}</p>;

/**
 * One stage of the order: where it stands, when it was requested and when it
 * was delivered (`deliveredLabel`: "Received" or "Submitted"), with what the
 * department gave (`children`).
 */
function StageCell({ status, requested, delivered, deliveredLabel, children }) {
    return (
        <>
            <StagePill status={status} />
            <Small>Requested {requested ? formatOrderDate(requested) : '—'}</Small>
            <Small className={delivered ? 'text-slate-700' : 'text-slate-400'}>
                {delivered ? `${deliveredLabel} ${formatOrderDate(delivered)}` : `Not ${deliveredLabel.toLowerCase()} yet`}
            </Small>
            {children}
        </>
    );
}

/**
 * The dashboard's order tracker: one row per order with where it stands
 * overall, its buyer deadline's countdown, and at each department (IE, CAD,
 * sample) its requested and delivered dates and its delay or advance, the sourcing filled in, and the
 * latest update. The latest update first; a search and a filter (by status,
 * or late) narrow it. Departments the user may not see are left out.
 */
export function OrderTracker() {
    const navigate = useNavigate();
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');

    useEffect(() => {
        let ignore = false;

        fetchOrderProgress()
            .then((result) => !ignore && setData(result))
            .catch((loadError) => !ignore && setError(loadError.message || 'Failed to load the order tracker.'));

        return () => {
            ignore = true;
        };
    }, []);

    const orders = data?.orders ?? [];
    const can = data?.can ?? {};
    const showIe = Boolean(can.ie);
    const showCad = Boolean(can.cad);
    // The merchant who created an order sees its sample without the sample sheet.
    const showSample = Boolean(can.samples) || orders.some((order) => order.sample);

    const query = search.trim().toLowerCase();
    const activeFilter = FILTERS.find((option) => option.value === filter) ?? FILTERS[0];
    const filtered = orders.filter((order) => activeFilter.test(order) && (!query || searchText(order).includes(query)));
    const pagination = usePagination(filtered, 10);
    const { page, setPage, total, totalPages, pageSize } = pagination;
    const columnCount = 6 + Number(showIe) + Number(showCad) + Number(showSample);
    const isLoading = data === null && !error;

    const changeFilter = (value) => {
        setFilter(value);
        setPage(1);
    };

    return (
        <Panel
            icon={ListChecks}
            title="Order Tracker"
            description="Where every order stands at each department: requested, delivered, and the delay or advance. The latest update first."
            actions={
                <>
                    <SearchInput
                        className="sm:w-64"
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(1);
                        }}
                        placeholder="Search customer, style, merchandiser..."
                    />
                    <Select value={filter} onValueChange={changeFilter}>
                        <SelectTrigger className="w-full rounded-xl border-slate-200 bg-white data-[size=default]:h-10 sm:w-[210px]">
                            <SlidersHorizontal className="text-slate-400" />
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            {FILTERS.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label} ({orders.filter(option.test).length})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </>
            }
            footer={
                !isLoading &&
                total > 0 && (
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
            {error && (
                <div className="px-6 pb-5">
                    <InlineAlert tone="red">{error}</InlineAlert>
                </div>
            )}

            {!error && (
                <Table>
                    <TableHeader className="bg-blue-50/60">
                        <TableRow className="hover:bg-transparent">
                            <TableHead className="w-[50px] pl-6 text-slate-700">SL</TableHead>
                            <TableHead className="text-slate-700">Order</TableHead>
                            <TableHead className="text-slate-700">Status</TableHead>
                            <TableHead className="text-slate-700">Buyer Deadline</TableHead>
                            {showIe && <TableHead className="text-slate-700">IE (SMV & CM)</TableHead>}
                            {showCad && <TableHead className="text-slate-700">CAD (Fab Cons)</TableHead>}
                            {showSample && <TableHead className="text-slate-700">Sample</TableHead>}
                            <TableHead className="text-slate-700">Sourcing</TableHead>
                            <TableHead className="pr-6 text-slate-700">Last Update</TableHead>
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
                                        icon={ListChecks}
                                        title={orders.length === 0 ? 'No orders yet' : 'No orders found'}
                                        description={
                                            orders.length === 0
                                                ? 'Each order shows here as soon as the merchandiser creates it.'
                                                : 'Try changing your search or filter.'
                                        }
                                    />
                                </TableCell>
                            </TableRow>
                        )}

                        {!isLoading &&
                            pagination.rows.map((order, index) => {
                                const stages = trackerStages(order);
                                const status = orderStatus(order);
                                const waiting = departmentsWaiting(order);
                                const sourcingDone = order.sourcing.filled === order.sourcing.total;
                                const update = order.last_update;
                                const openOrder = () => navigate(`/order/${order.id}`);

                                return (
                                    // The whole row opens the order's details page, by click or Enter.
                                    <TableRow
                                        key={order.id}
                                        role="link"
                                        tabIndex={0}
                                        aria-label={`Open the details of ${order.customer}, style ${order.style}`}
                                        title="Open the order details"
                                        onClick={openOrder}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter') {
                                                openOrder();
                                            }
                                        }}
                                        className="group cursor-pointer border-slate-100 align-top hover:bg-blue-50/60 focus-visible:bg-blue-50/60 focus-visible:outline-none"
                                    >
                                        <TableCell className="pt-4 pl-6 font-medium text-slate-500">{(page - 1) * pageSize + index + 1}</TableCell>
                                        <TableCell className="py-3.5">
                                            <span className="font-medium text-slate-900 group-hover:text-blue-600 group-hover:underline group-focus-visible:text-blue-600 group-focus-visible:underline">
                                                {order.customer} · Style {order.style}
                                            </span>
                                            <Small>
                                                {order.item_name} · {Number(order.order_qty).toLocaleString()} pcs
                                            </Small>
                                            <Small className="text-slate-400">
                                                {order.buying_office}
                                                {order.merchandiser && ` · ${order.merchandiser}`}
                                            </Small>
                                        </TableCell>
                                        <TableCell className="py-3.5">
                                            <OrderStatusPill order={order} />
                                            {status === 'in_progress' && <Small className="text-slate-500">Waiting for {waiting.join(', ')}</Small>}
                                        </TableCell>
                                        <TableCell className="py-3.5">
                                            <StagePill status={stages.deadline} />
                                            <Small className={order.buyer_deadline ? 'text-slate-700' : 'text-slate-400'}>
                                                {order.buyer_deadline ? formatOrderDate(order.buyer_deadline) : 'Not given'}
                                            </Small>
                                        </TableCell>
                                        {showIe && (
                                            <TableCell className="py-3.5">
                                                <StageCell
                                                    status={stages.ie}
                                                    requested={order.ie.requested}
                                                    delivered={order.ie.received}
                                                    deliveredLabel="Received"
                                                >
                                                    {order.ie.received && (
                                                        <Small className="text-slate-700">
                                                            SMV {formatSmv(order.ie.smv)} · CM {formatCm(order.ie.cm)}
                                                        </Small>
                                                    )}
                                                    {order.ie.authorized_on ? (
                                                        <Small className="font-medium text-emerald-700">
                                                            Authorized {formatOrderDate(order.ie.authorized_on)}
                                                            {order.ie.authorized_by && ` · ${order.ie.authorized_by}`}
                                                        </Small>
                                                    ) : (
                                                        <Small className="text-amber-700">Not authorized yet</Small>
                                                    )}
                                                </StageCell>
                                            </TableCell>
                                        )}
                                        {showCad && (
                                            <TableCell className="py-3.5">
                                                <StageCell
                                                    status={stages.cad}
                                                    requested={order.cad.requested}
                                                    delivered={order.cad.received}
                                                    deliveredLabel="Received"
                                                >
                                                    {order.cad.received && (
                                                        <Small className="text-slate-700">
                                                            {formatConsumption(order.cad.fabric_consumption, order.cad.fabric_consumption_unit)}
                                                        </Small>
                                                    )}
                                                </StageCell>
                                            </TableCell>
                                        )}
                                        {showSample && (
                                            <TableCell className="py-3.5">
                                                {order.sample ? (
                                                    <StageCell
                                                        status={stages.sample}
                                                        requested={order.sample.requested}
                                                        delivered={order.sample.submitted}
                                                        deliveredLabel="Submitted"
                                                    >
                                                        {order.sample.dev_sample_qty && (
                                                            <Small className="text-slate-700">
                                                                {order.sample.dev_sample_qty} {order.sample.dev_sample_qty === 1 ? 'pc' : 'pcs'}
                                                            </Small>
                                                        )}
                                                    </StageCell>
                                                ) : (
                                                    <span className="text-slate-300">—</span>
                                                )}
                                            </TableCell>
                                        )}
                                        <TableCell className="py-3.5">
                                            <StatusPill tone={sourcingDone ? 'emerald' : 'amber'} className="normal-case">
                                                {sourcingDone ? 'Complete' : `${order.sourcing.filled} of ${order.sourcing.total} filled`}
                                            </StatusPill>
                                        </TableCell>
                                        <TableCell className="py-3.5 pr-6">
                                            {update ? (
                                                <>
                                                    <p className="text-sm font-medium whitespace-nowrap text-slate-800">{update.what}</p>
                                                    <Small>
                                                        {update.by ? `${update.by} · ` : ''}
                                                        <span title={update.at ? new Date(update.at).toLocaleString('en-GB') : undefined}>
                                                            {update.at ? timeAgo(update.at) : '—'}
                                                        </span>
                                                    </Small>
                                                </>
                                            ) : (
                                                <span className="text-slate-300">—</span>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                    </TableBody>
                </Table>
            )}
        </Panel>
    );
}
