import { Hourglass, MoreHorizontal, Pencil, Plus, SlidersHorizontal, Trash2 } from 'lucide-react';

import { DEADLINE_FILTERS, daysLabel, deadlinesOf, hasOwnDeadline } from '@/components/deadline/deadlineOptions';
import { StagePill } from '@/components/ieTechnical/ieTechnicalOptions';
import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

/**
 * One row per order with its IE and CAD deadline: the days (its own, or the
 * standard days), when each is due and where it stands. An order with the
 * standard days can be given its own (Set deadline); one with its own can be
 * edited, or deleted to go back to the standard days. The page owns the
 * search, filter and paging so its stat cards can set the filter.
 */
export default function DeadlineTable({
    orders = [],
    rows = [],
    standard,
    isLoading,
    search,
    onSearchChange,
    filter,
    onFilterChange,
    pagination,
    deletingId,
    onAdd,
    onEdit,
    onRequestDelete,
    canCreate = false,
    canUpdate = false,
    canDelete = false,
}) {
    const showActionColumn = canCreate || canUpdate || canDelete;
    const columnCount = showActionColumn ? 5 : 4;
    const { page, setPage, total, totalPages, pageSize } = pagination;

    return (
        <Panel
            icon={Hourglass}
            title="Order Deadlines"
            description={`Every order, newest inquiry first. Without its own deadline an order has the standard ${daysLabel(standard.ie_days)} for IE and ${daysLabel(standard.cad_days)} for CAD.`}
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
                            <SelectValue placeholder="Deadline" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All orders</SelectItem>
                            {DEADLINE_FILTERS.map((option) => (
                                <SelectItem key={option.value} value={option.value}>
                                    {option.label}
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
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Customer / Style</TableHead>
                        <TableHead className="text-slate-700">IE (SMV & CM) Deadline</TableHead>
                        <TableHead className="text-slate-700">CAD Deadline</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading deadlines...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Hourglass}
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
                            const { ie, cad } = deadlinesOf(order, standard);
                            const own = hasOwnDeadline(order);
                            const name = `style ${order.style}`;

                            return (
                                <TableRow key={order.id} className="border-slate-100 hover:bg-blue-50/40">
                                    <TableCell className="pl-6 font-medium text-slate-500">{(page - 1) * pageSize + index + 1}</TableCell>
                                    <TableCell className="py-3.5">
                                        <p className="font-medium text-slate-900">{order.customer?.name}</p>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Style {order.style} · {order.item_name}
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">{order.buying_office?.name}</p>
                                    </TableCell>
                                    <TableCell>
                                        <DeadlineCell deadline={ie} notStarted="Not requested" />
                                    </TableCell>
                                    <TableCell>
                                        <DeadlineCell deadline={cad} notStarted="Not requested" />
                                    </TableCell>
                                    {showActionColumn && (
                                        <TableCell className="pr-6 text-right">
                                            {!own
                                                ? canCreate && (
                                                      <Button
                                                          variant="outline"
                                                          size="sm"
                                                          className="rounded-lg"
                                                          onClick={() => onAdd?.(order)}
                                                          aria-label={`Set a deadline for ${name}`}
                                                      >
                                                          <Plus /> Set deadline
                                                      </Button>
                                                  )
                                                : (canUpdate || canDelete) && (
                                                      <DropdownMenu>
                                                          <DropdownMenuTrigger asChild>
                                                              <Button
                                                                  variant="ghost"
                                                                  size="icon"
                                                                  className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                                  aria-label={`Actions for the deadline of ${name}`}
                                                                  disabled={deletingId === order.id}
                                                              >
                                                                  <MoreHorizontal />
                                                              </Button>
                                                          </DropdownMenuTrigger>
                                                          <DropdownMenuContent align="end" className="rounded-xl">
                                                              {canUpdate && (
                                                                  <DropdownMenuItem onClick={() => onEdit?.(order)}>
                                                                      <Pencil className="mr-2 h-4 w-4" /> Edit deadline
                                                                  </DropdownMenuItem>
                                                              )}
                                                              {canDelete && (
                                                                  <DropdownMenuItem
                                                                      className="text-red-600 focus:text-red-600"
                                                                      onClick={() => onRequestDelete?.(order)}
                                                                  >
                                                                      <Trash2 className="mr-2 h-4 w-4" /> Delete deadline
                                                                  </DropdownMenuItem>
                                                              )}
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

/** The days (marked when the order's own), where it stands and when it is due. */
function DeadlineCell({ deadline, notStarted }) {
    return (
        <div className="space-y-1">
            <div className="flex flex-wrap items-center gap-1.5">
                <span className="text-sm font-medium text-slate-800">{daysLabel(deadline.days)}</span>
                {deadline.own ? (
                    <StatusPill tone="blue" className="normal-case">
                        Own
                    </StatusPill>
                ) : (
                    <span className="text-xs text-slate-400">Standard</span>
                )}
            </div>
            {deadline.start ? (
                <div className="flex flex-wrap items-center gap-1.5">
                    <StagePill status={deadline.status} />
                    <span className="text-xs text-slate-400">Due {formatOrderDate(deadline.due)}</span>
                </div>
            ) : (
                <p className="text-xs text-slate-400">{notStarted}</p>
            )}
        </div>
    );
}
