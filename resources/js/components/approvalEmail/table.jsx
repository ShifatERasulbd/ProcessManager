import { Mail, MailCheck, MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Panel, SearchInput, TablePagination } from '@/components/layout/page';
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

export default function ApprovalEmailTable({
    approvalEmails = [],
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
    // Shown in the header, before the search box.
    headerAction = null,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 5 : 4;

    const [search, setSearch] = useState('');
    const query = search.trim().toLowerCase();
    const filtered = query
        ? approvalEmails.filter(
              (approvalEmail) =>
                  approvalEmail.email.toLowerCase().includes(query) ||
                  (approvalEmail.creator?.name || '').toLowerCase().includes(query),
          )
        : approvalEmails;

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={MailCheck}
            title="All Approval Emails"
            description="Email addresses that receive approval requests, in alphabetical order."
            actions={
                <>
                    {headerAction}
                    <SearchInput
                        value={search}
                        onChange={(event) => {
                            setSearch(event.target.value);
                            setPage(1);
                        }}
                        placeholder="Search emails..."
                    />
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
                        itemLabel="emails"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">Email</TableHead>
                        <TableHead className="text-slate-700">Added By</TableHead>
                        <TableHead className="text-slate-700">Added On</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading approval emails...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={MailCheck}
                                    title={approvalEmails.length === 0 ? 'No approval emails yet' : 'No approval emails found'}
                                    description={
                                        approvalEmails.length === 0
                                            ? 'Add the first email address that should receive approval requests.'
                                            : 'Try a different search term.'
                                    }
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((approvalEmail, index) => (
                            <TableRow key={approvalEmail.id} className="border-slate-100 hover:bg-blue-50/40">
                                <TableCell className="pl-6 font-medium text-slate-500">
                                    {(page - 1) * pageSize + index + 1}
                                </TableCell>
                                <TableCell className="py-3.5">
                                    <div className="flex items-center gap-3">
                                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-600">
                                            <Mail className="h-4 w-4" />
                                        </div>
                                        <a
                                            href={`mailto:${approvalEmail.email}`}
                                            className="font-medium text-slate-900 hover:text-blue-600 hover:underline"
                                        >
                                            {approvalEmail.email}
                                        </a>
                                    </div>
                                </TableCell>
                                <TableCell className="text-slate-600">{approvalEmail.creator?.name || '—'}</TableCell>
                                <TableCell className="text-slate-600">{formatAddedOn(approvalEmail.created_at)}</TableCell>
                                {showActionColumn && (
                                    <TableCell className="pr-6 text-right">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                    aria-label={`Actions for ${approvalEmail.email}`}
                                                    disabled={deletingId === approvalEmail.id}
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" className="rounded-xl">
                                                {canUpdate && (
                                                    <DropdownMenuItem onClick={() => onEdit?.(approvalEmail.id)}>
                                                        <Pencil className="mr-2 h-4 w-4" /> Edit email
                                                    </DropdownMenuItem>
                                                )}
                                                {canDelete && (
                                                    <DropdownMenuItem
                                                        className="text-red-600 focus:text-red-600"
                                                        onClick={() => onRequestDelete?.(approvalEmail)}
                                                    >
                                                        <Trash2 className="mr-2 h-4 w-4" /> Delete email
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
