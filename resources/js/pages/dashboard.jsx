import { useEffect, useState } from 'react';

import { HeaderCard } from '@/components/dashboard/Header-Card';
import { PendingOrdersChart } from '@/components/dashboard/chart';
import { OrderTracker } from '@/components/dashboard/orderTracker';
import { InlineAlert, PageHeader } from '@/components/layout/page';

import { useAppContext } from '@/context/AppContext';

import { fetchDashboardSummary } from '@/pages/Dashboard/api';

export default function Dashboard() {
    const { setPageTitle, can } = useAppContext();
    const [summary, setSummary] = useState(null);
    const [summaryError, setSummaryError] = useState('');

    useEffect(() => {
        setPageTitle('Dashboard');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        fetchDashboardSummary()
            .then((next) => {
                if (!ignore) {
                    setSummary(next);
                }
            })
            .catch((error) => {
                if (!ignore) {
                    setSummaryError(error.message || 'Failed to load the dashboard.');
                }
            });

        return () => {
            ignore = true;
        };
    }, []);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Welcome back!"
                title="Dashboard"
                description={<>Here&rsquo;s what&rsquo;s happening with your platform today.</>}
                illustration
            />

            {summaryError && <InlineAlert tone="red">{summaryError}</InlineAlert>}

            <HeaderCard
                summary={summary}
                show={{ users: can('read-users'), buyers: can('read-customers'), suppliers: can('read-suppliers') }}
            />

            {can('read-orders') && <OrderTracker />}

            {can('read-orders') && <PendingOrdersChart />}
        </div>
    );
}
