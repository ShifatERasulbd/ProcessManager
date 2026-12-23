import { useMemo, useState } from 'react';
import { KeyRound, Lock, Save, ShieldCheck, Users } from 'lucide-react';

import {
    EmptyState,
    FIELD_INPUT_CLASS,
    FormActions,
    FormCheckbox,
    FormField,
    FormSection,
    InitialsAvatar,
    InlineAlert,
    Panel,
    PrimaryButton,
    SearchInput,
} from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

const ACTIONS = ['create', 'read', 'update', 'delete'];

function formatCategoryName(category = '') {
    return category
        .split('-')
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ');
}

function actionOf(permission) {
    return permission.action || permission.slug.split('-')[0];
}

/**
 * Create/edit form for a role: name, a module × action permission matrix,
 * and (optionally) the users who have the role.
 *
 * `form` is { name, permissions: number[], user_ids: number[] }.
 */
export default function RoleForm({
    form,
    setForm,
    errors = {},
    onClearError,
    permissionsByCategory = [],
    users = [],
    showMembers = false,
    isProtected = false,
    readOnly = false,
    readOnlyMessage = '',
    isSubmitting = false,
    submitLabel = 'Save',
    submittingLabel = 'Saving...',
    onSubmit,
    onCancel,
}) {
    const [memberSearch, setMemberSearch] = useState('');
    const disabled = isSubmitting || readOnly;

    const selectedPermissions = useMemo(() => new Set(form.permissions), [form.permissions]);
    const selectedUsers = useMemo(() => new Set(form.user_ids), [form.user_ids]);

    const grantableIds = useMemo(
        () =>
            permissionsByCategory
                .flatMap((group) => group.permissions)
                .filter((permission) => permission.grantable !== false)
                .map((permission) => permission.id),
        [permissionsByCategory],
    );
    const hasUngrantable = permissionsByCategory.some((group) => group.permissions.some((permission) => permission.grantable === false));

    const filteredUsers = useMemo(() => {
        const query = memberSearch.trim().toLowerCase();
        if (!query) {
            return users;
        }
        return users.filter((user) => user.name?.toLowerCase().includes(query) || user.email?.toLowerCase().includes(query));
    }, [users, memberSearch]);

    const setPermissions = (ids, checked) => {
        setForm((previous) => {
            const next = new Set(previous.permissions);
            ids.forEach((id) => (checked ? next.add(id) : next.delete(id)));
            return { ...previous, permissions: [...next] };
        });
        onClearError?.('permission_ids');
    };

    const toggleUser = (userId) => {
        setForm((previous) => {
            const next = new Set(previous.user_ids);
            if (next.has(userId)) {
                next.delete(userId);
            } else {
                next.add(userId);
            }
            return { ...previous, user_ids: [...next] };
        });
        onClearError?.('user_ids');
    };

    const handleNameChange = (event) => {
        const { value } = event.target;
        setForm((previous) => ({ ...previous, name: value }));
        onClearError?.('name');
    };

    const allSelected = grantableIds.length > 0 && grantableIds.every((id) => selectedPermissions.has(id));
    const permissionError = firstError(errors, 'permission_ids');
    const memberError = firstError(errors, 'user_ids');

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            {readOnlyMessage && (
                <InlineAlert tone="amber" icon={Lock}>
                    {readOnlyMessage}
                </InlineAlert>
            )}

            <FormSection icon={ShieldCheck} title="Role Details" description="Give the role a name people will recognise.">
                <FormField
                    label="Role Name"
                    htmlFor="role-name"
                    required={!isProtected}
                    hint={isProtected ? 'This role cannot be renamed.' : undefined}
                    error={errors.name?.[0]}
                    className="max-w-md"
                >
                    <Input
                        id="role-name"
                        name="name"
                        value={form.name || ''}
                        onChange={handleNameChange}
                        placeholder="e.g. Merchandiser"
                        aria-invalid={Boolean(errors.name)}
                        className={FIELD_INPUT_CLASS}
                        disabled={disabled || isProtected}
                    />
                </FormField>
            </FormSection>

            <Panel
                icon={KeyRound}
                title="Permissions"
                description="Choose what users with this role can do in each module."
                actions={
                    !isProtected &&
                    grantableIds.length > 0 && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="rounded-xl"
                            disabled={disabled}
                            onClick={() => setPermissions(grantableIds, !allSelected)}
                        >
                            {allSelected ? 'Clear all' : 'Select all'}
                        </Button>
                    )
                }
            >
                {isProtected ? (
                    <div className="border-t border-slate-100 p-6">
                        <InlineAlert tone="blue" icon={ShieldCheck}>
                            This role has every permission, including ones added later. Its name and permissions can't be
                            changed, and it can't be deleted.
                        </InlineAlert>
                    </div>
                ) : permissionsByCategory.length === 0 ? (
                    <div className="border-t border-slate-100">
                        <EmptyState icon={KeyRound} title="No permissions available" />
                    </div>
                ) : (
                    <div className="border-t border-slate-100">
                        <Table>
                            <TableHeader className="bg-blue-50/60">
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="pl-6 text-slate-700">Module</TableHead>
                                    {ACTIONS.map((action) => (
                                        <TableHead key={action} className="text-center capitalize text-slate-700">
                                            {action}
                                        </TableHead>
                                    ))}
                                    <TableHead className="pr-6 text-center text-slate-700">All</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {permissionsByCategory.map((group) => {
                                    const label = group.label || formatCategoryName(group.category);
                                    const byAction = Object.fromEntries(group.permissions.map((permission) => [actionOf(permission), permission]));
                                    const rowGrantable = group.permissions
                                        .filter((permission) => permission.grantable !== false)
                                        .map((permission) => permission.id);
                                    const rowAll = rowGrantable.length > 0 && rowGrantable.every((id) => selectedPermissions.has(id));

                                    return (
                                        <TableRow key={group.category} className="border-slate-100 hover:bg-blue-50/40">
                                            <TableCell className="py-3.5 pl-6 font-medium text-slate-900">{label}</TableCell>
                                            {ACTIONS.map((action) => {
                                                const permission = byAction[action];

                                                return (
                                                    <TableCell key={action} className="text-center">
                                                        {permission ? (
                                                            <FormCheckbox
                                                                className="align-middle"
                                                                aria-label={permission.name}
                                                                title={permission.grantable === false ? "You don't have this permission, so you can't grant it." : permission.name}
                                                                checked={selectedPermissions.has(permission.id)}
                                                                disabled={disabled || permission.grantable === false}
                                                                onCheckedChange={(checked) => setPermissions([permission.id], checked === true)}
                                                            />
                                                        ) : (
                                                            <span className="text-slate-300">—</span>
                                                        )}
                                                    </TableCell>
                                                );
                                            })}
                                            <TableCell className="pr-6 text-center">
                                                <FormCheckbox
                                                    className="align-middle"
                                                    aria-label={`All ${label} permissions`}
                                                    checked={rowAll}
                                                    disabled={disabled || rowGrantable.length === 0}
                                                    onCheckedChange={(checked) => setPermissions(rowGrantable, checked === true)}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {((hasUngrantable && !isProtected) || permissionError) && (
                    <div className="space-y-1 border-t border-slate-100 px-6 py-3">
                        {hasUngrantable && !isProtected && (
                            <p className="text-xs text-slate-500">
                                Greyed-out boxes are permissions you don't have, so you can't grant them.
                            </p>
                        )}
                        {permissionError && <p className="text-xs text-red-500">{permissionError}</p>}
                    </div>
                )}
            </Panel>

            {showMembers && (
                <Panel
                    icon={Users}
                    title="Members"
                    description={`${selectedUsers.size === 1 ? '1 user has' : `${selectedUsers.size} users have`} this role.`}
                    actions={
                        <SearchInput
                            value={memberSearch}
                            onChange={(event) => setMemberSearch(event.target.value)}
                            placeholder="Search users..."
                        />
                    }
                >
                    <div className="max-h-80 divide-y divide-slate-100 overflow-y-auto border-t border-slate-100">
                        {filteredUsers.length === 0 ? (
                            <EmptyState
                                icon={Users}
                                title={users.length === 0 ? 'No users yet' : 'No users found'}
                                description={users.length === 0 ? undefined : 'Try a different search term.'}
                            />
                        ) : (
                            filteredUsers.map((user) => {
                                const checked = selectedUsers.has(user.id);

                                return (
                                    <label
                                        key={user.id}
                                        className={cn(
                                            'flex items-center gap-3 px-6 py-3 transition-colors',
                                            checked && 'bg-blue-50/50',
                                            disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:bg-blue-50/40',
                                        )}
                                    >
                                        <FormCheckbox checked={checked} disabled={disabled} onCheckedChange={() => toggleUser(user.id)} />
                                        <InitialsAvatar name={user.name || ''} className="h-9 w-9 text-xs" />
                                        <span className="min-w-0">
                                            <span className="block truncate text-sm font-medium text-slate-900">{user.name}</span>
                                            <span className="block truncate text-xs text-slate-500">{user.email}</span>
                                        </span>
                                    </label>
                                );
                            })
                        )}
                    </div>
                    {memberError && <p className="border-t border-slate-100 px-6 py-3 text-xs text-red-500">{memberError}</p>}
                </Panel>
            )}

            <FormActions
                note={
                    isProtected ? (
                        'Only the member list of this role can change.'
                    ) : (
                        <>
                            <span className="text-red-500">*</span> Required fields
                        </>
                    )
                }
            >
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={disabled}>
                    <Save /> {isSubmitting ? submittingLabel : submitLabel}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
