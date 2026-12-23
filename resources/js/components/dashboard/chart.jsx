import { CircleCheck, ChevronRight, Hourglass } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Cell, Pie, PieChart, Tooltip } from 'recharts';

import { EmptyState, InlineAlert, Panel } from '@/components/layout/page';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';
import { fetchPendingOrders } from '@/pages/Dashboard/api';

// The stages in process order. `key` matches DashboardController::pendingOrders;
// `path` is where the waiting orders are worked on (none for sourcing, which is
// filled in per order from the Orders page), shown to those with `permission`.
// `color` is one blue, light to dark along the process: the order is in the
// color, and a stage with nothing pending (no slice) never leaves two
// look-alike shades side by side. `ink` is the count's color on the slice.
const STAGES = [
    { key: 'approval', label: 'Approval', detail: 'IE, CAD, sample and sourcing done, not approved yet', path: '/order?status=pending', permission: 'read-orders', color: '#84b9f3', ink: '#0f172a' },
    { key: 'sourcing', label: 'Sourcing', detail: 'Sourcing not complete yet', color: '#519ced', ink: '#0f172a' },
    { key: 'ie_technical', label: 'IE Technical', detail: 'SMV & CM not authorized yet', path: '/ie-technical', permission: 'read-ie-technical', color: '#257de0', ink: '#ffffff' },
    { key: 'cad', label: 'CAD', detail: 'No fab cons yet', path: '/cad', permission: 'read-cad', color: '#1b64be', ink: '#ffffff' },
    { key: 'sample', label: 'Sample', detail: 'No sample submitted yet', path: '/sample', permission: 'read-samples', color: '#0e3d7e', ink: '#ffffff' },
];

const PIE_SIZE = 220;
const RADIAN = Math.PI / 180;

/** The slices open with an animation, unless the system asks for less motion. */
const prefersReducedMotion = () => typeof window !== 'undefined' && Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)').matches);

const plural = (count, word) => `${count.toLocaleString()} ${word}${count === 1 ? '' : 's'}`;

/** The count on its slice, when the slice is big enough to hold it. */
function SliceLabel({ cx, cy, midAngle, outerRadius, percent, payload }) {
    if (percent < 0.06) {
        return null;
    }

    const radius = outerRadius * 0.64;
    const x = cx + radius * Math.cos(-midAngle * RADIAN);
    const y = cy + radius * Math.sin(-midAngle * RADIAN);

    return (
        <text x={x} y={y} fill={payload.ink} textAnchor="middle" dominantBaseline="central" fontSize={13} fontWeight={600}>
            {payload.count.toLocaleString()}
        </text>
    );
}

function SliceTooltip({ active, payload, total }) {
    const slice = active ? payload?.[0]?.payload : null;

    if (!slice) {
        return null;
    }

    return (
        <div className="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm shadow-lg">
            <p className="flex items-center gap-2 font-medium text-slate-900">
                <span className="size-2.5 rounded-[3px]" style={{ backgroundColor: slice.color }} />
                {slice.label}
            </p>
            <p className="mt-0.5 text-slate-700">
                <span className="font-semibold tabular-nums">{slice.count.toLocaleString()}</span> of {plural(total, 'order')}
            </p>
            <p className="text-xs text-slate-500">{slice.detail}</p>
        </div>
    );
}

/** One legend row: the stage's swatch, name and count, linking to its page. */
function LegendRow({ stage, count, total, to, isActive, isDimmed, onActivate, onDeactivate }) {
    const summary = `${stage.label}: ${count.toLocaleString()} of ${plural(total, 'order')} pending. ${stage.detail}.`;
    const rowClass = cn(
        'flex items-center gap-3 rounded-xl px-3 py-2 transition-[background-color,opacity]',
        isActive && 'bg-blue-50/70',
        isDimmed && 'opacity-50',
    );
    const handlers = { onMouseEnter: onActivate, onMouseLeave: onDeactivate, onFocus: onActivate, onBlur: onDeactivate };

    const content = (
        <>
            <span className="size-3 shrink-0 rounded-[3px]" style={{ backgroundColor: stage.color }} aria-hidden="true" />
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium text-slate-900">{stage.label}</span>
                <span className="block truncate text-xs text-slate-500">{stage.detail}</span>
            </span>
            <span className="shrink-0 text-sm whitespace-nowrap text-slate-500">
                <span className="text-base font-semibold text-slate-900 tabular-nums">{count.toLocaleString()}</span>
                <span className="ml-1 tabular-nums">of {total.toLocaleString()}</span>
            </span>
            <ChevronRight className={cn('h-4 w-4 shrink-0', to ? 'text-slate-400' : 'invisible')} aria-hidden="true" />
        </>
    );

    if (!to) {
        return (
            <li className={rowClass} title={summary} {...handlers}>
                {content}
            </li>
        );
    }

    return (
        <li>
            <Link
                to={to}
                title={`${summary} Open ${stage.label}.`}
                aria-label={`${summary} Open ${stage.label}.`}
                className={cn(rowClass, 'hover:bg-blue-50/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/30')}
                {...handlers}
            >
                {content}
            </Link>
        </li>
    );
}

/**
 * The dashboard chart: a pie of how many orders are waiting at each stage,
 * with a legend that gives each stage's count out of all orders. The stages
 * run side by side, so an order waiting at several stages is in several slices.
 */
export function PendingOrdersChart() {
    const navigate = useNavigate();
    const { can } = useAppContext();
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    // The stage hovered or focused, in the pie or the legend: the others dim.
    const [activeKey, setActiveKey] = useState(null);

    useEffect(() => {
        let ignore = false;

        fetchPendingOrders()
            .then((result) => !ignore && setData(result))
            .catch((loadError) => !ignore && setError(loadError.message || 'Failed to load the pending orders.'));

        return () => {
            ignore = true;
        };
    }, []);

    const total = data?.total ?? 0;
    const stages = STAGES.map((stage) => ({
        ...stage,
        count: Number(data?.pending?.[stage.key]) || 0,
        to: stage.path && can(stage.permission) ? stage.path : null,
    }));
    const slices = stages.filter((stage) => stage.count > 0);

    return (
        <Panel
            icon={Hourglass}
            title="Pending Orders"
            description={
                data
                    ? `How many of the ${plural(total, 'order')} are waiting at each stage. An order waiting at more than one stage is in more than one slice.`
                    : 'How many orders are waiting at each stage.'
            }
            className="h-full"
        >
            <div className="px-6 pb-6">
                {error && <InlineAlert tone="red">{error}</InlineAlert>}

                {!error && !data && (
                    <div className="flex flex-col items-center gap-6 sm:flex-row" aria-busy="true" aria-label="Loading pending orders">
                        <div className="shrink-0 animate-pulse rounded-full bg-slate-100" style={{ width: PIE_SIZE, height: PIE_SIZE }} />
                        <div className="w-full flex-1 space-y-3">
                            {STAGES.map((stage) => (
                                <div key={stage.key} className="h-10 animate-pulse rounded-xl bg-slate-100" />
                            ))}
                        </div>
                    </div>
                )}

                {data && total === 0 && (
                    <EmptyState icon={Hourglass} title="No orders yet" description="Pending orders show here once orders are added." />
                )}

                {data && total > 0 && slices.length === 0 && (
                    <EmptyState icon={CircleCheck} title="Nothing pending" description="Every order is through every stage." />
                )}

                {data && slices.length > 0 && (
                    <div className="flex flex-col items-center gap-6 sm:flex-row sm:items-center">
                        {/* The legend below carries every number, for screen readers and keyboards too. */}
                        <div className="shrink-0" aria-hidden="true">
                            <PieChart width={PIE_SIZE} height={PIE_SIZE}>
                                <Pie
                                    data={slices}
                                    dataKey="count"
                                    nameKey="label"
                                    cx="50%"
                                    cy="50%"
                                    outerRadius={PIE_SIZE / 2 - 4}
                                    startAngle={90}
                                    endAngle={-270}
                                    stroke="#ffffff"
                                    strokeWidth={2}
                                    labelLine={false}
                                    label={SliceLabel}
                                    isAnimationActive={!prefersReducedMotion()}
                                    onMouseEnter={(slice) => setActiveKey(slice?.payload?.key ?? slice?.key ?? null)}
                                    onMouseLeave={() => setActiveKey(null)}
                                    onClick={(slice) => {
                                        const to = slice?.payload?.to ?? slice?.to;
                                        if (to) {
                                            navigate(to);
                                        }
                                    }}
                                >
                                    {slices.map((slice) => (
                                        <Cell
                                            key={slice.key}
                                            fill={slice.color}
                                            fillOpacity={activeKey && activeKey !== slice.key ? 0.35 : 1}
                                            cursor={slice.to ? 'pointer' : 'default'}
                                        />
                                    ))}
                                </Pie>
                                <Tooltip content={<SliceTooltip total={total} />} isAnimationActive={false} />
                            </PieChart>
                        </div>

                        <ul className="w-full min-w-0 flex-1 space-y-1">
                            {stages.map((stage) => (
                                <LegendRow
                                    key={stage.key}
                                    stage={stage}
                                    count={stage.count}
                                    total={total}
                                    to={stage.to}
                                    isActive={activeKey === stage.key}
                                    isDimmed={activeKey !== null && activeKey !== stage.key}
                                    onActivate={() => setActiveKey(stage.key)}
                                    onDeactivate={() => setActiveKey(null)}
                                />
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </Panel>
    );
}
