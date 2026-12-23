import { MoreHorizontal, Pencil, ShieldCheck, Trash2, Users } from 'lucide-react';
import { useState } from 'react';

import { EmptyState, Panel, SearchInput, StatusPill, TablePagination } from '@/components/layout/page';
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

const ACTION_ORDER = ['create', 'read', 'update', 'delete'];

function formatCategoryName(category = '') {
  return category
    .split('-')
    .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
    .join(' ');
}

/** [{ category, label, actions: ['create', 'read'] }] in a stable order. */
function summarizeAccess(permissions = []) {
  const byCategory = new Map();

  permissions.forEach((permission) => {
    const category = permission.category || 'other';
    const action = permission.slug?.split('-')[0];
    if (!byCategory.has(category)) {
      byCategory.set(category, new Set());
    }
    byCategory.get(category).add(action);
  });

  return [...byCategory.entries()].map(([category, actions]) => ({
    category,
    label: formatCategoryName(category),
    actions: ACTION_ORDER.filter((action) => actions.has(action)),
  }));
}

function AccessSummary({ role }) {
  if (role.is_protected) {
    return <StatusPill tone="violet">Full access</StatusPill>;
  }

  const groups = summarizeAccess(role.permissions);

  if (groups.length === 0) {
    return <span className="text-sm text-slate-400">No permissions</span>;
  }

  return (
    <div className="flex flex-wrap gap-1.5">
      {groups.map((group) => (
        <span
          key={group.category}
          className="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-xs text-slate-700 ring-1 ring-inset ring-slate-500/10"
        >
          <span className="font-medium">{group.label}</span>
          <span className="text-slate-500">
            · {group.actions.length === ACTION_ORDER.length
              ? 'Full'
              : group.actions.map((action) => action[0].toUpperCase() + action.slice(1)).join(', ')}
          </span>
        </span>
      ))}
    </div>
  );
}

export function RoleTable({
  roles = [],
  isLoading = false,
  onEdit,
  onRequestDelete,
  deletingId = null,
  canUpdate = false,
  canDelete = false,
}) {
  const showActionColumn = canUpdate || canDelete;
  const columnCount = showActionColumn ? 5 : 4;

  const [search, setSearch] = useState('');
  const filtered = roles.filter((r) => {
    const q = search.toLowerCase();
    return (
      r.name?.toLowerCase().includes(q) ||
      (r.permissions || []).some((p) => p.name?.toLowerCase().includes(q))
    );
  });

  const { page, setPage, rows, total, totalPages, pageSize } = usePagination(filtered, 10);

  return (
    <Panel
      icon={ShieldCheck}
      title="All Roles"
      description="Each role is a set of permissions. Users get the access of every role they have."
      actions={
        <SearchInput
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
          placeholder="Search roles or permissions..."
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
            itemLabel="roles"
          />
        )
      }
    >
      <Table>
        <TableHeader className="bg-blue-50/60">
          <TableRow className="hover:bg-transparent">
            <TableHead className="w-[60px] pl-6 text-slate-700">SL</TableHead>
            <TableHead className="text-slate-700">Role</TableHead>
            <TableHead className="text-slate-700">Access</TableHead>
            <TableHead className="text-center text-slate-700">Users</TableHead>
            {showActionColumn && <TableHead className="pr-6 text-right text-slate-700">Action</TableHead>}
          </TableRow>
        </TableHeader>
        <TableBody>
          {isLoading && (
            <TableRow className="hover:bg-transparent">
              <TableCell colSpan={columnCount} className="py-16 text-center text-sm text-muted-foreground">
                Loading roles...
              </TableCell>
            </TableRow>
          )}

          {!isLoading && total === 0 && (
            <TableRow className="hover:bg-transparent">
              <TableCell colSpan={columnCount}>
                <EmptyState
                  icon={ShieldCheck}
                  title={roles.length === 0 ? 'No roles yet' : 'No roles found'}
                  description={roles.length === 0 ? 'Create a role to start giving people access.' : 'Try a different search term.'}
                />
              </TableCell>
            </TableRow>
          )}

          {!isLoading &&
            rows.map((role, index) => {
              const canEditRow = canUpdate && role.can_edit !== false;
              const canDeleteRow = canDelete && role.can_delete !== false;

              return (
                <TableRow key={role.id} className="border-slate-100 hover:bg-blue-50/40">
                  <TableCell className="pl-6 font-medium text-slate-500">
                    {(page - 1) * pageSize + index + 1}
                  </TableCell>
                  <TableCell className="py-3.5">
                    <div className="flex items-center gap-3">
                      <div
                        className={
                          role.is_protected
                            ? 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-violet-100 text-violet-600'
                            : 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-600'
                        }
                      >
                        <ShieldCheck className="h-5 w-5" />
                      </div>
                      <div className="min-w-0">
                        <p className="truncate font-medium text-slate-900">{role.name}</p>
                        <p className="text-xs text-slate-500">{role.is_protected ? 'System role' : 'Custom role'}</p>
                      </div>
                    </div>
                  </TableCell>
                  <TableCell className="whitespace-normal">
                    <AccessSummary role={role} />
                  </TableCell>
                  <TableCell className="text-center">
                    <span className="inline-flex items-center gap-1.5 font-semibold text-slate-900">
                      <Users className="h-3.5 w-3.5 text-slate-400" />
                      {role.users_count ?? 0}
                    </span>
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
                              aria-label={`Actions for ${role.name}`}
                              disabled={deletingId === role.id}
                            >
                              <MoreHorizontal />
                            </Button>
                          </DropdownMenuTrigger>
                          <DropdownMenuContent align="end" className="rounded-xl">
                            {canEditRow && (
                              <DropdownMenuItem onClick={() => onEdit?.(role.id)}>
                                <Pencil className="mr-2 h-4 w-4" /> Edit
                              </DropdownMenuItem>
                            )}
                            {canDeleteRow && (
                              <DropdownMenuItem
                                className="text-red-600 focus:text-red-600"
                                onClick={() => onRequestDelete?.(role)}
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
