import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ClipboardList, Hourglass, ShieldCheck, TriangleAlert } from 'lucide-react';

import { DEFAULT_DEADLINE_DAYS, PROCEDURE_FILTERS } from '@/components/ieTechnical/ieTechnicalOptions';
import IeTechnicalTable from '@/components/ieTechnical/table';
import { InlineAlert, PageHeader, StatCard, StatGrid } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { usePagination } from '@/hooks/use-pagination';

import { fetchIeTechnicalOrders } from './api';

const filterFor = (value) => PROCEDURE_FILTERS.find((option) => option.value === value);

/** Every order with its IE Technical procedure, as in the IE sheet. */
export default function IeTechnical() {
    const navigate = useNavigate();
    const { setPageTitle, can } = useAppContext();
    const [orders, setOrders] = useState([]);
    const [defaultDays, setDefaultDays] = useState(DEFAULT_DEADLINE_DAYS);
    const [isLoading, setIsLoading] = useState(true);
    const [errorMessage, setErrorMessage] = useState('');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');

    useEffect(() => {
        setPageTitle('IE Technical');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setErrorMessage('');

            try {
                const data = await fetchIeTechnicalOrders();
                if (!ignore) {
                    setOrders(Array.isArray(data?.orders) ? data.orders : []);
                    setDefaultDays(data?.default_deadline_days ?? DEFAULT_DEADLINE_DAYS);
                }
            } catch (error) {
                if (!ignore) {
                    setErrorMessage(error.message || 'Failed to load orders.');
                }
            } finally {
                if (!ignore) {
                    setIsLoading(false);
                }
            }
        }

        load();

        return () => {
            ignore = true;
        };
    }, []);

    const count = (value) => orders.filter((order) => filterFor(value).matches(order.ie_technical, defaultDays)).length;

    const q = search.trim().toLowerCase();
    const filtered = orders.filter((order) => {
        const matchesSearch =
            !q ||
            [order.customer?.name, order.style, order.item_name, order.buying_office?.name].join(' ').toLowerCase().includes(q);
        const matchesFilter = filter === 'all' || filterFor(filter).matches(order.ie_technical, defaultDays);

        return matchesSearch && matchesFilter;
    });

    const pagination = usePagination(filtered, 10);

    const showOnly = (value) => {
        setFilter((current) => (current === value ? 'all' : value));
        pagination.setPage(1);
    };

    const stat = (value) => (isLoading ? '—' : value);

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="IE Technical"
                title="IE Technical"
                description="SMV & CM from IE, and their authorization by IE & Technical, for every order."
            />

            {errorMessage && <InlineAlert tone="red">{errorMessage}</InlineAlert>}

            <StatGrid>
                <StatCard title="Total Orders" value={stat(orders.length)} icon={ClipboardList} tone="blue" onClick={() => showOnly('all')} />
                <StatCard title="Waiting on IE" value={stat(count('waiting-ie'))} icon={Hourglass} tone="amber" onClick={() => showOnly('waiting-ie')} />
                <StatCard title="Late or Overdue" value={stat(count('late'))} icon={TriangleAlert} tone="red" onClick={() => showOnly('late')} />
                <StatCard title="To Authorize" value={stat(count('to-authorize'))} icon={ShieldCheck} tone="violet" onClick={() => showOnly('to-authorize')} />
            </StatGrid>

            <IeTechnicalTable
                orders={orders}
                rows={pagination.rows}
                defaultDays={defaultDays}
                isLoading={isLoading}
                search={search}
                onSearchChange={(value) => {
                    setSearch(value);
                    pagination.setPage(1);
                }}
                filter={filter}
                onFilterChange={(value) => {
                    setFilter(value);
                    pagination.setPage(1);
                }}
                pagination={pagination}
                canUpdate={can('update-ie-technical')}
                onEdit={(order) => navigate(`/ie-technical/${order.id}/edit`)}
            />
        </div>
    );
}
