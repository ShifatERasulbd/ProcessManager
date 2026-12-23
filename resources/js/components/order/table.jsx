import { Calculator, Check, ClipboardList, Eye, Factory, FileSpreadsheet, FileText, ImageIcon, MoreHorizontal, Paperclip, Pencil, Send, SlidersHorizontal, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { BuyerDeadlinePill, ITEM_TYPES, OrderStatusPill, formatFileSize, formatOrderDate, orderStatus } from '@/components/order/orderOptions';
import { costingSummary } from '@/components/order/costingOptions';
import { SOURCING_FIELDS, sourcingFilled } from '@/components/order/sourcingOptions';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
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
import { usePagination } from '@/hooks/use-pagination';
import { cn } from '@/lib/utils';

export default function OrderTable({
    title = 'All Orders',
    description = 'Every inquiry with its buyer deadline, newest inquiry first.',
    emptyTitle = 'No orders yet',
    emptyDescription = 'Create the first order to start tracking costing.',
    orders = [],
    // Pass onView to open an order's details by clicking its row, and to show
    // "View details" in each row's menu.
    onView,
    onEdit,
    // Pass onSourcing to show "Sourcing" (fabric mill, down and zipper suppliers and prices) in each row's menu.
    onSourcing,
    // Pass onCosting to show "Costing" (freight, duty and other costs) in each row's menu.
    onCosting,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
    // Pass onRequestApprove to show the Approve button on orders pending approval.
    onRequestApprove,
    approvingId,
    // Pass onRequestEmailSuppliers to show "Email suppliers" in each row's menu. Only
    // approved orders can be sent; on the others it shows greyed out, with the reason.
    onRequestEmailSuppliers,
    // Pass tabs ([{ value, label, count }]) with activeTab and onTabChange to
    // show a tab bar above the table.
    tabs,
    activeTab,
    onTabChange,
}) {
    const showActionColumn = Boolean(onView) || canUpdate || canDelete || Boolean(onRequestEmailSuppliers);
    const columnCount = 8 + Number(showActionColumn);

    const [search, setSearch] = useState('');
    const [officeFilter, setOfficeFilter] = useState('all');

    // Offices that appear on the orders, for the filter.
    const offices = [...new Set(orders.map((order) => order.buying_office?.name).filter(Boolean))].sort((a, b) => a.localeCompare(b));

    const filtered = orders.filter((order) => {
        const q = search.toLowerCase();
        const matchesSearch = [order.customer?.name, order.style, order.item_name, order.buying_office?.name, order.composition]
            .join(' ')
            .toLowerCase()
            .includes(q);
        const matchesOffice = officeFilter === 'all' || order.buying_office?.name === officeFilter;

        return matchesSearch && matchesOffice;
    });

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={ClipboardList}
            title={title}
            description={description}
            actions={
                <>
                    <SearchInput
                        className="sm:w-64"
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(1);
                        }}
                        placeholder="Search customer, style, item, fabric..."
                    />
                    <Select
                        value={officeFilter}
                        onValueChange={(value) => {
                            setOfficeFilter(value);
                            setPage(1);
                        }}
                    >
                        <SelectTrigger className="w-full rounded-xl border-slate-200 bg-white data-[size=default]:h-10 sm:w-[180px]">
                            <SlidersHorizontal className="text-slate-400" />
                            <SelectValue placeholder="Buying office" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All buying offices</SelectItem>
                            {offices.map((office) => (
                                <SelectItem key={office} value={office}>
                                    {office}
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
            {tabs?.length > 0 && (
                <OrderTabs
                    tabs={tabs}
                    value={activeTab}
                    onChange={(value) => {
                        onTabChange?.(value);
                        setPage(1);
                    }}
                />
            )}
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Buying Office</TableHead>
                        <TableHead className="text-slate-700">Customer / Style</TableHead>
                        <TableHead className="text-slate-700">Item Received</TableHead>
                        <TableHead className="text-right text-slate-700">Qty / MOQ</TableHead>
                        <TableHead className="text-slate-700">Inquiry Date</TableHead>
                        <TableHead className="text-slate-700">Buyer Deadline</TableHead>
                        <TableHead className="text-slate-700">Status</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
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
                                    icon={ClipboardList}
                                    title={orders.length === 0 ? emptyTitle : 'No orders found'}
                                    description={
                                        orders.length === 0
                                            ? emptyDescription
                                            : 'Try changing your search or filter.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((order, index) => (
                            <TableRow
                                key={order.id}
                                className={cn('border-slate-100 hover:bg-blue-50/40', onView && 'cursor-pointer')}
                                onClick={onView ? (event) => isRowClick(event) && onView(order) : undefined}
                            >
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="font-medium text-slate-900">{order.buying_office?.name}</TableCell>
                                <TableCell className="py-3.5">
                                    {onView ? (
                                        <button
                                            type="button"
                                            onClick={() => onView(order)}
                                            className="text-left font-medium text-slate-900 hover:text-blue-600 hover:underline"
                                        >
                                            {order.customer?.name}
                                        </button>
                                    ) : (
                                        <p className="font-medium text-slate-900">{order.customer?.name}</p>
                                    )}
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        Style {order.style} · {order.item_name}
                                    </p>
                                    {order.composition && (
                                        <p className="mt-0.5 max-w-xs truncate text-[11px] text-slate-400" title={order.composition}>
                                            {order.composition}
                                        </p>
                                    )}
                                </TableCell>
                                <TableCell className="whitespace-normal">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {(order.item_received || []).map((item) => (
                                            <StatusPill key={item} tone="slate" className="normal-case">
                                                {item}
                                            </StatusPill>
                                        ))}
                                        <OrderFilesMenu order={order} />
                                    </div>
                                </TableCell>
                                <TableCell className="text-right font-semibold text-slate-900">
                                    {Number(order.order_qty).toLocaleString()}
                                </TableCell>
                                <TableCell className="text-slate-600">{formatOrderDate(order.inquiry_date)}</TableCell>
                                <TableCell className="text-slate-600">
                                    {/* The day the buyer wants the costing by, with its countdown until the order is approved. */}
                                    <div className="flex flex-col items-start gap-1">
                                        <span>{order.costing_requested_date ? formatOrderDate(order.costing_requested_date) : '—'}</span>
                                        {order.approval !== 'approved' && <BuyerDeadlinePill order={order} />}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <OrderStatusPill order={order} />
                                        {onRequestApprove && orderStatus(order) === 'pending' && (
                                            <Button
                                                size="sm"
                                                className="h-7 rounded-lg bg-emerald-600 px-2.5 text-xs text-white shadow-sm hover:bg-emerald-700"
                                                onClick={() => onRequestApprove(order)}
                                                disabled={approvingId === order.id || deletingId === order.id}
                                                aria-label={`Approve order for ${order.customer?.name} style ${order.style}`}
                                            >
                                                <Check className="h-3.5 w-3.5" />
                                                {approvingId === order.id ? 'Approving...' : 'Approve'}
                                            </Button>
                                        )}
                                    </div>
                                </TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        {/* Not modal: with it open, a click on the row still opens the order. */}
                                        <DropdownMenu modal={false}>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${order.customer?.name} style ${order.style}`}
                                                    disabled={deletingId === order.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {onView && (
                                                    <DropdownMenuItem onClick={() => onView(order)}>
                                                        <Eye className="mr-2 h-4 w-4" /> View details
                                                    </DropdownMenuItem>
                                                )}
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(order.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit order
                                                    </DropdownMenuItem>
                                                )}
                                                {onSourcing && (
                                                    <DropdownMenuItem onClick={() => onSourcing(order)} className="items-start">
                                                        <Factory className="mt-0.5 mr-2 h-4 w-4" />
                                                        <span>
                                                            Sourcing
                                                            <span className="block text-[11px] text-slate-500">
                                                                {sourcingFilled(order)} of {SOURCING_FIELDS.length} filled
                                                            </span>
                                                        </span>
                                                    </DropdownMenuItem>
                                                )}
                                                {onCosting && (
                                                    <DropdownMenuItem onClick={() => onCosting(order)} className="items-start">
                                                        <Calculator className="mt-0.5 mr-2 h-4 w-4" />
                                                        <span>
                                                            Costing
                                                            <span className="block text-[11px] text-slate-500">{costingSummary(order)}</span>
                                                        </span>
                                                    </DropdownMenuItem>
                                                )}
                                                {onRequestEmailSuppliers &&
                                                    (orderStatus(order) === 'approved' ? (
                                                        <DropdownMenuItem onClick={() => onRequestEmailSuppliers(order)}>
                                                            <Send className="mr-2 h-4 w-4" /> Email suppliers
                                                        </DropdownMenuItem>
                                                    ) : (
                                                        <DropdownMenuItem disabled className="items-start">
                                                            <Send className="mt-0.5 mr-2 h-4 w-4" />
                                                            <span>
                                                                Email suppliers
                                                                <span className="block text-[11px] text-slate-500">After a superior approves it</span>
                                                            </span>
                                                        </DropdownMenuItem>
                                                    ))}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(order)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete order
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

/** Underlined tabs with a count on each, such as "Pending approval 3". */
function OrderTabs({ tabs, value, onChange }) {
    return (
        <div role="tablist" aria-label="Order status" className="flex gap-6 overflow-x-auto border-y border-slate-100 px-6">
            {tabs.map((tab) => {
                const active = tab.value === value;

                return (
                    <button
                        key={tab.value}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => onChange(tab.value)}
                        className={cn(
                            '-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 py-3 text-sm font-medium transition-colors',
                            active
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800',
                        )}
                    >
                        {tab.label}
                        {tab.count != null && (
                            <span
                                className={cn(
                                    'rounded-full px-2 py-0.5 text-[11px] font-semibold tabular-nums',
                                    active ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600',
                                )}
                            >
                                {tab.count}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}

/**
 * Whether a click on a row should open the order: not a click on one of its
 * buttons, links or menus, and not the end of selecting text to copy. The
 * menus (actions, files) open in a portal outside the row, but React still
 * passes their clicks up to it, so clicks from outside the row's own DOM are
 * ignored too.
 */
function isRowClick(event) {
    const target = event.target;

    if (!(target instanceof Element) || !event.currentTarget.contains(target)) {
        return false;
    }

    if (target.closest('button, a, input, select, textarea, label, [role="menuitem"]')) {
        return false;
    }

    return !window.getSelection()?.toString();
}

/** A paperclip with the number of files the buyer sent; opens a menu to view each one. */
function OrderFilesMenu({ order }) {
    const files = order.attachments || [];

    if (files.length === 0) {
        return null;
    }

    const groups = ITEM_TYPES.map((type) => [type, files.filter((file) => file.type === type)]).filter(([, list]) => list.length > 0);

    return (
        // Not modal: with it open, a click on the row still opens the order.
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <button
                    type="button"
                    className="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-600/15 transition hover:bg-blue-100"
                    aria-label={`${files.length} ${files.length === 1 ? 'file' : 'files'} for ${order.customer?.name} style ${order.style}`}
                >
                    <Paperclip className="h-3.5 w-3.5" />
                    {files.length}
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-72 rounded-xl">
                {groups.map(([type, list], index) => (
                    <div key={type}>
                        {index > 0 && <DropdownMenuSeparator />}
                        <DropdownMenuLabel className="text-xs text-slate-500">{type}</DropdownMenuLabel>
                        {list.map((file) => {
                            const FileIcon = file.is_image
                                ? ImageIcon
                                : /\.xlsx?$/i.test(file.original_name)
                                  ? FileSpreadsheet
                                  : FileText;

                            return (
                                <DropdownMenuItem key={file.id} asChild>
                                    <a href={file.url} target="_blank" rel="noopener noreferrer" className="cursor-pointer">
                                        <FileIcon className="h-4 w-4 shrink-0 text-slate-500" />
                                        <span className="min-w-0 flex-1 truncate" title={file.original_name}>
                                            {file.original_name}
                                        </span>
                                        <span className="shrink-0 text-[11px] text-slate-400">{formatFileSize(file.size)}</span>
                                    </a>
                                </DropdownMenuItem>
                            );
                        })}
                    </div>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
