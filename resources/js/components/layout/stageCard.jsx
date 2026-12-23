import { cn } from '@/lib/utils';

// Columns for each number of tiles, so rows come out even where they can.
const COLUMNS = {
    1: 'sm:grid-cols-1',
    2: 'sm:grid-cols-2',
    3: 'sm:grid-cols-3',
    4: 'sm:grid-cols-2 lg:grid-cols-4',
    5: 'sm:grid-cols-3 xl:grid-cols-5',
    6: 'sm:grid-cols-3',
};

/**
 * Where an order stands with a department (requested, deadline, received,
 * delay or advance), as tiles in one card: `items` are { label, value, hint }.
 * Shown, not edited: the server keeps these values. `className` sets how many
 * columns of the form grid it spans.
 */
export default function StageCard({ items, className }) {
    return (
        <div className={cn('overflow-hidden rounded-2xl border border-blue-100 bg-blue-50/60', className)}>
            {/* Each tile draws its left and top line; the outer ones are tucked under the card's edge. */}
            <div className={cn('-ml-px -mt-px grid grid-cols-1', COLUMNS[items.length] ?? 'sm:grid-cols-3')}>
                {items.map((item) => (
                    <div key={item.label} className="min-w-0 border-l border-t border-blue-100 px-4 py-3">
                        <p className="text-xs font-medium text-slate-500">{item.label}</p>
                        <div className="mt-1 text-sm font-semibold text-slate-900">{item.value}</div>
                        {item.hint && <p className="mt-0.5 text-xs text-slate-500">{item.hint}</p>}
                    </div>
                ))}
            </div>
        </div>
    );
}
