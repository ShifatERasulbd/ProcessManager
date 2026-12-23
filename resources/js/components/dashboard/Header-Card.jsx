import { Handshake, Tags, Truck, Users } from 'lucide-react';
import { useNavigate } from 'react-router-dom';

import { StatCard, StatGrid } from '@/components/layout/page';

// The category cards take these colours in turn.
const CATEGORY_TONES = ['emerald', 'violet', 'orange', 'amber', 'red', 'blue'];

/** "Down Suppliers" (from "down" too); a category already named "... Supplier(s)" keeps its name. */
function categoryTitle(name) {
    const named = name.trim().charAt(0).toUpperCase() + name.trim().slice(1);

    return /suppliers?$/i.test(named) ? named : `${named} Suppliers`;
}

/**
 * The dashboard's cards: total users, total buyers (the customers), total
 * suppliers and one card for each supplier category with how many
 * suppliers are in it. `summary` is what /api/dashboard/summary returns,
 * null while it loads; a card shows only for those who may see its list
 * (`show`: { users, buyers, suppliers }). Each opens its list.
 */
export function HeaderCard({ summary, show }) {
    const navigate = useNavigate();
    const value = (number) => (summary ? Number(number ?? 0).toLocaleString() : '—');
    const suppliers = summary?.suppliers;

    const cards = [
        show.users && { key: 'users', title: 'Total Users', value: value(summary?.users), icon: Users, tone: 'blue', path: '/users' },
        show.buyers && { key: 'buyers', title: 'Total Buyers', value: value(summary?.buyers), hint: 'On the Customer list', icon: Handshake, tone: 'emerald', path: '/customer' },
        show.suppliers && {
            key: 'suppliers',
            title: 'Total Suppliers',
            value: value(suppliers?.total),
            hint: suppliers ? `In ${suppliers.by_category.length} ${suppliers.by_category.length === 1 ? 'category' : 'categories'}` : undefined,
            icon: Truck,
            tone: 'violet',
            path: '/supplier',
        },
        ...(suppliers?.by_category ?? []).map((category, index) => ({
            key: `category-${category.id}`,
            title: categoryTitle(category.name),
            value: value(category.count),
            hint: 'Supplier category',
            icon: Tags,
            tone: CATEGORY_TONES[index % CATEGORY_TONES.length],
            path: `/supplier?category=${category.id}`,
        })),
        suppliers?.uncategorized > 0 && {
            key: 'category-none',
            title: 'Suppliers Without a Category',
            value: value(suppliers.uncategorized),
            hint: 'Give them a category on the Supplier page',
            icon: Tags,
            tone: 'amber',
            path: '/supplier?category=none',
        },
    ].filter(Boolean);

    if (cards.length === 0) {
        return null;
    }

    return (
        <StatGrid className="col-span-full">
            {cards.map(({ key, path, ...card }) => (
                <StatCard key={key} {...card} onClick={() => navigate(path)} />
            ))}
        </StatGrid>
    );
}
