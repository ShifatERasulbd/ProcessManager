import { Lock, ShieldCheck } from 'lucide-react';

import { FormCheckbox, StatusPill } from '@/components/layout/page';
import { cn } from '@/lib/utils';

const SUPER_ADMIN_SLUG = 'super-admin';

/** A role name as a pill; Super Admin stands out in violet. */
export function RolePill({ role }) {
    return <StatusPill tone={role.slug === SUPER_ADMIN_SLUG ? 'violet' : 'blue'}>{role.name}</StatusPill>;
}

/**
 * Role picker for the user form.
 *
 * mode "edit": a card per role from /api/roles/options. Roles with
 * `assignable: false` include access the current user lacks, so they are locked.
 * mode "readonly": the user's `currentRoles`, for people editing their own
 * profile without permission to change roles.
 */
export default function RoleAssignment({
    mode = 'edit',
    roles = [],
    selectedIds = [],
    currentRoles = [],
    onToggle,
    error,
    loadError,
    disabled = false,
}) {
    if (mode === 'readonly') {
        return (
            <div className="space-y-3">
                <div className="flex flex-wrap gap-2">
                    {currentRoles.length > 0 ? (
                        currentRoles.map((role) => <RolePill key={role.id} role={role} />)
                    ) : (
                        <p className="text-sm text-slate-500">No roles assigned.</p>
                    )}
                </div>
                <p className="text-xs text-slate-400">Only an administrator can change roles.</p>
            </div>
        );
    }

    if (loadError) {
        return <p className="text-sm text-red-500">{loadError}</p>;
    }

    if (roles.length === 0) {
        return <p className="text-sm text-slate-500">No roles yet. Create one on the Roles page first.</p>;
    }

    return (
        <div className="space-y-3">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {roles.map((role) => {
                    const checked = selectedIds.includes(role.id);
                    const locked = role.assignable === false;

                    return (
                        <label
                            key={role.id}
                            title={locked ? "This role includes access you don't have, so you can't assign or remove it." : undefined}
                            className={cn(
                                'flex items-center gap-3 rounded-xl border p-3.5 transition-colors',
                                checked ? 'border-blue-500 bg-blue-50/60 ring-1 ring-blue-500/20' : 'border-slate-200 bg-white',
                                locked || disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer hover:border-blue-300 hover:bg-blue-50/40',
                            )}
                        >
                            <FormCheckbox
                                checked={checked}
                                disabled={disabled || locked}
                                onCheckedChange={() => onToggle?.(role.id)}
                            />
                            <span
                                className={cn(
                                    'flex h-9 w-9 shrink-0 items-center justify-center rounded-full',
                                    role.slug === SUPER_ADMIN_SLUG ? 'bg-violet-100 text-violet-600' : 'bg-blue-100 text-blue-600',
                                )}
                            >
                                <ShieldCheck className="h-4 w-4" />
                            </span>
                            <span className="min-w-0 flex-1 truncate text-sm font-medium text-slate-900">{role.name}</span>
                            {locked && <Lock className="h-3.5 w-3.5 shrink-0 text-slate-400" />}
                        </label>
                    );
                })}
            </div>

            {error && <p className="text-xs text-red-500">{error}</p>}
        </div>
    );
}
