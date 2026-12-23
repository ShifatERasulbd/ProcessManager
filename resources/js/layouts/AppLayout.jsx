import { useEffect, useState } from 'react';
import { Outlet, useNavigate } from 'react-router-dom';
import { AppSidebar } from '@/components/app-sidebar';
import { GlobalSearch } from '@/components/search/globalSearch';
import { UserMenu } from '@/components/user-menu';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import { useAppContext } from '@/context/AppContext';

export default function AppLayout() {
    const navigate = useNavigate();
    const { pageTitle, user, refreshUser, isAccessReady } = useAppContext();
    const [loadError, setLoadError] = useState('');

    // Load the user with their roles and permissions. Also runs when the user
    // came from a response without them (e.g. registration).
    useEffect(() => {
        if (isAccessReady) {
            return;
        }

        let ignore = false;
        setLoadError('');

        refreshUser().catch((error) => {
            if (ignore) {
                return;
            }

            if (error.status === 401) {
                navigate('/', { replace: true });
                return;
            }

            setLoadError('Could not load your account. Refresh the page to try again.');
        });

        return () => {
            ignore = true;
        };
    }, [isAccessReady, refreshUser, navigate]);

    return (
        <SidebarProvider>
            <AppSidebar />

            <SidebarInset className="print:m-0 print:shadow-none">
                <header className="flex h-14 items-center justify-between gap-4 border-b border-border bg-background px-4 md:px-6 print:hidden">
                    <div className="flex min-w-0 items-center gap-3">
                        <SidebarTrigger className="md:hidden" />
                        <h1 className="truncate text-sm font-semibold md:text-base">{pageTitle}</h1>
                    </div>

                    {/* Search everything the user may see (Ctrl+K). */}
                    <div className="flex flex-1 justify-end sm:justify-center">{isAccessReady && <GlobalSearch />}</div>

                    <UserMenu user={user} />
                </header>

                {/* Shared page canvas: every module inherits the dashboard background. */}
                <div className="flex-1 bg-gradient-to-br from-slate-50 via-blue-50/60 to-white p-4 md:p-6 print:bg-none print:p-0">
                    {loadError ? <p className="text-sm text-destructive">{loadError}</p> : <Outlet />}
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}
