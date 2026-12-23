import { createContext, useCallback, useContext, useMemo, useState } from 'react';

const AppContext = createContext(null);

async function requestCurrentUser() {
    const response = await fetch('/api/user', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        const error = new Error('Failed to load your account.');
        error.status = response.status;
        throw error;
    }

    return response.json();
}

export function AppProvider({ children }) {
    const [user, setUser] = useState(null);
    const [pageTitle, setPageTitle] = useState('Dashboard');

    const permissionSet = useMemo(() => new Set(user?.permissions ?? []), [user]);

    // /api/user returns `permissions`; other responses (e.g. register) do not.
    const isAccessReady = Array.isArray(user?.permissions);

    /**
     * can('update', 'users') or can('update-users').
     * Super Admins can do everything. The backend enforces the same rules;
     * this only decides what to show.
     */
    const can = useCallback(
        (actionOrSlug, resource) => {
            if (!user) {
                return false;
            }

            if (user.is_super_admin) {
                return true;
            }

            const slug = resource ? `${actionOrSlug}-${resource}` : actionOrSlug;
            return permissionSet.has(slug);
        },
        [user, permissionSet],
    );

    const hasRole = useCallback((slug) => (user?.roles ?? []).some((role) => role.slug === slug), [user]);

    // Call after changing roles or permissions that may affect the signed-in user.
    const refreshUser = useCallback(async () => {
        const payload = await requestCurrentUser();
        setUser(payload);
        return payload;
    }, []);

    const value = useMemo(
        () => ({ user, setUser, refreshUser, isAccessReady, pageTitle, setPageTitle, can, hasRole }),
        [user, refreshUser, isAccessReady, pageTitle, can, hasRole],
    );

    return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
}

export function useAppContext() {
    const ctx = useContext(AppContext);
    if (!ctx) throw new Error('useAppContext must be used within AppProvider');
    return ctx;
}
