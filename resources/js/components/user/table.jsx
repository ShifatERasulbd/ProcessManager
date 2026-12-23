import { Mail, MoreHorizontal, Pencil, Phone, Trash2, Users } from 'lucide-react';
import { useState } from 'react';

import {
    EmptyState,
    InitialsAvatar,
    Panel,
    SearchInput,
    TablePagination,
} from '@/components/layout/page';
import { RolePill } from '@/components/user/roleAssignment';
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

export default function UserTable({
    users = [],
    onEdit,
    onRequestDelete,
    deletingId,
    isLoading,
    canUpdate = false,
    canDelete = false,
    currentUserId = null,
}) {
    const showActionColumn = canUpdate || canDelete;
    const columnCount = showActionColumn ? 5 : 4;

    const [search, setSearch] = useState('');
    const filtered = users.filter((u) => {
        const q = search.toLowerCase();
        return (
            u.name?.toLowerCase().includes(q) ||
            u.email?.toLowerCase().includes(q) ||
            u.company_name?.toLowerCase().includes(q) ||
            (u.roles || []).some((role) => role.name?.toLowerCase().includes(q))
        );
    });

    const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

    return (
        <Panel
            icon={Users}
            title="All Users"
            description="Everyone who can sign in, and the roles that decide what they can do."
            actions={
                <SearchInput
                    value={search}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                    placeholder="Search users or roles..."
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
                        itemLabel="users"
                    />
                )
            }
        >
            <Table>
                <TableHeader className="bg-blue-50/60">
                    <TableRow className="hover:bg-transparent">
                        <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
                        <TableHead className="text-slate-700">User</TableHead>
                        <TableHead className="text-slate-700">Contact</TableHead>
                        <TableHead className="text-slate-700">Roles</TableHead>
                        {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {isLoading && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                                Loading users...
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading && total === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={columnCount}>
                                <EmptyState
                                    icon={Users}
                                    title={users.length === 0 ? 'No users yet' : 'No users found'}
                                    description={users.length === 0 ? 'Add the first user to get started.' : 'Try a different search term.'}
                                />
                            </TableCell>
                        </TableRow>
                    )}

                    {!isLoading &&
                        rows.map((user, index) => {
                            const isSelf = Number(user.id) === Number(currentUserId);
                            // can_manage is false for users who have access the current user lacks.
                            const canEditRow = canUpdate && user.can_manage !== false;
                            const canDeleteRow = canDelete && user.can_manage !== false && !isSelf;

                            return (
                                <TableRow key={user.id} className="border-slate-100 hover:bg-blue-50/40">
                                    <TableCell className="pl-6 font-medium text-slate-500">
                                        {(page - 1) * pageSize + index + 1}
                                    </TableCell>
                                    <TableCell className="py-3.5">
                                        <div className="flex items-center gap-3">
                                            {user.avatar ? (
                                                <img src={user.avatar} alt="" className="h-10 w-10 shrink-0 rounded-full object-cover" />
                                            ) : (
                                                <InitialsAvatar name={user.name || ''} />
                                            )}
                                            <div className="min-w-0">
                                                <p className="truncate font-medium text-slate-900">
                                                    {user.name}
                                                    {isSelf && <span className="ml-1.5 text-xs font-normal text-slate-400">(you)</span>}
                                                </p>
                                                <p className="truncate text-xs text-slate-500">{user.company_name || '—'}</p>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <p className="flex items-center gap-2 text-slate-700">
                                            <Mail className="h-3.5 w-3.5 text-slate-400" /> {user.email || '—'}
                                        </p>
                                        <p className="mt-1 flex items-center gap-2 text-xs text-slate-500">
                                            <Phone className="h-3.5 w-3.5 text-slate-400" /> {user.phone_number || '—'}
                                        </p>
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        <div className="flex flex-wrap gap-1.5">
                                            {(user.roles || []).length > 0 ? (
                                                user.roles.map((role) => <RolePill key={role.id} role={role} />)
                                            ) : (
                                                <span className="text-sm text-slate-400">No role</span>
                                            )}
                                        </div>
                                    </TableCell>
                                    {showActionColumn && (
                                        <TableCell className="pr-6 text-right">
                                            {canEditRow || canDeleteRow ? (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="rounded-full text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                                            aria-label={`Actions for ${user.name}`}
                                                            disabled={deletingId === user.id}
                                                        >
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="rounded-xl">
                                                        {canEditRow && (
                                                            <DropdownMenuItem onClick={() => onEdit?.(user.id)}>
                                                                <Pencil className="mr-2 h-4 w-4" /> Edit
                                                            </DropdownMenuItem>
                                                        )}
                                                        {canDeleteRow && (
                                                            <DropdownMenuItem
                                                                className="text-red-600 focus:text-red-600"
                                                                onClick={() => onRequestDelete?.(user)}
                                                            >
                                                                <Trash2 className="mr-2 h-4 w-4" /> Delete
                                                            </DropdownMenuItem>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            ) : (
                                                <span className="pr-3 text-slate-300">—</span>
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
