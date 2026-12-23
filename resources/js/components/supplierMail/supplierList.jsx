import { useState } from 'react';
import { Link } from 'react-router-dom';

import { CardList, ListToolbar, Tag, timeAgo } from '@/components/supplierMail/mailParts';
import { cn } from '@/lib/utils';

const TABS = [
    { value: 'all', label: 'All' },
    { value: 'picked', label: 'Picked' },
];

/**
 * The middle pane of the Suppliers folder: click a supplier to pick or unpick
 * it. Suppliers without an email address cannot be picked. The search matches
 * the name, category, contact person, email and phone.
 * `lastEmailed` maps a supplier id to when this order was last sent to it.
 */
export default function SupplierList({ suppliers, pickedIds, onToggle, lastEmailed, isLoading, loadError, canAddSuppliers, disabled }) {
    const [tab, setTab] = useState('all');
    const [search, setSearch] = useState('');

    const query = search.trim().toLowerCase();
    const shown = suppliers.filter(
        (supplier) =>
            (tab === 'all' || pickedIds.has(supplier.id)) &&
            (!query ||
                [supplier.name, supplier.category?.name, supplier.contact_person, supplier.email, supplier.phone].some((value) =>
                    (value || '').toLowerCase().includes(query),
                )),
    );

    let empty = null;
    if (isLoading) {
        empty = 'Loading suppliers...';
    } else if (loadError) {
        empty = loadError;
    } else if (suppliers.length === 0) {
        empty = (
            <>
                No suppliers yet.{' '}
                {canAddSuppliers && (
                    <Link to="/supplier/add" className="font-medium text-blue-600 hover:underline">
                        Add a supplier
                    </Link>
                )}
            </>
        );
    } else if (shown.length === 0) {
        empty = tab === 'picked' && !query ? 'No suppliers picked yet.' : 'No suppliers match your search.';
    }

    return (
        <>
            <ListToolbar
                search={search}
                onSearch={setSearch}
                tabs={TABS}
                tab={tab}
                onTab={setTab}
                placeholder="Name, category or email"
            />

            <CardList empty={empty}>
                {shown.map((supplier) => {
                    const picked = pickedIds.has(supplier.id);
                    const hasEmail = Boolean(supplier.email);
                    const emailedAt = lastEmailed.get(supplier.id);

                    return (
                        <button
                            key={supplier.id}
                            type="button"
                            onClick={() => onToggle(supplier.id)}
                            disabled={!hasEmail || disabled}
                            aria-pressed={picked}
                            className={cn(
                                'flex w-full flex-col gap-1.5 rounded-lg border p-3 text-left text-sm transition-colors',
                                picked ? 'border-blue-200 bg-blue-50/70' : 'border-slate-200 hover:bg-slate-50',
                                !hasEmail && 'cursor-not-allowed opacity-60 hover:bg-transparent',
                            )}
                        >
                            <div className="flex w-full items-center gap-2">
                                <span className="truncate font-semibold text-slate-900">{supplier.name}</span>
                                {picked && <span className="h-2 w-2 shrink-0 rounded-full bg-blue-600" aria-hidden />}
                                <span className="ml-auto shrink-0 text-xs text-slate-500">
                                    {emailedAt ? `emailed ${timeAgo(emailedAt)}` : ''}
                                </span>
                            </div>
                            {supplier.contact_person && (
                                <p className="truncate text-xs font-medium text-slate-700">{supplier.contact_person}</p>
                            )}
                            <p className="line-clamp-2 text-xs text-slate-500">
                                {hasEmail ? supplier.email : 'No email address. Add one on the Suppliers page to email this supplier.'}
                                {supplier.phone && hasEmail && ` · ${supplier.phone}`}
                            </p>
                            <div className="flex flex-wrap gap-1.5">
                                {supplier.category && <Tag tone="outline">{supplier.category.name}</Tag>}
                                {picked && <Tag tone="blue">picked</Tag>}
                                {emailedAt && <Tag tone="dark">emailed</Tag>}
                                {!hasEmail && <Tag tone="red">no email</Tag>}
                            </div>
                        </button>
                    );
                })}
            </CardList>
        </>
    );
}
