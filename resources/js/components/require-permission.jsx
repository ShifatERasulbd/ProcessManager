import { ShieldAlert } from 'lucide-react';
import { Link } from 'react-router-dom';

import { LoadingState, Panel } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';

export function AccessDenied({ message = "You don't have permission to view this page." }) {
    return (
        <Panel className="mx-auto max-w-lg">
            <div className="flex flex-col items-center gap-4 px-6 py-12 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-full bg-red-100 text-red-600">
                    <ShieldAlert className="h-7 w-7" />
                </div>
                <div className="space-y-1">
                    <h2 className="text-lg font-semibold text-slate-900">Access denied</h2>
                    <p className="text-sm text-muted-foreground">{message}</p>
                    <p className="text-sm text-muted-foreground">Ask an administrator to give you a role that includes it.</p>
                </div>
                <Button asChild variant="outline" className="rounded-xl">
                    <Link to="/dashboard">Back to dashboard</Link>
                </Button>
            </div>
        </Panel>
    );
}

export function AccessLoading() {
    return <LoadingState />;
}

/** Renders children only for a Super Admin. */
export function RequireSuperAdmin({ children }) {
    const { isAccessReady, user } = useAppContext();

    if (!isAccessReady) {
        return <AccessLoading />;
    }

    if (!user?.is_super_admin) {
        return <AccessDenied message="Only a Super Admin can open this page." />;
    }

    return children;
}

/**
 * Renders children only if the signed-in user has `permission`
 * (a slug such as "read-users").
 */
export function RequirePermission({ permission, children }) {
    const { isAccessReady, can } = useAppContext();

    if (!isAccessReady) {
        return <AccessLoading />;
    }

    if (!can(permission)) {
        return <AccessDenied />;
    }

    return children;
}
