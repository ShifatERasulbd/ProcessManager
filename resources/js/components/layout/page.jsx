import {
    ArrowLeft,
    ArrowUp,
    ChevronLeft,
    ChevronRight,
    CircleAlert,
    CircleCheck,
    Info,
    LoaderCircle,
    Search,
    TriangleAlert,
} from 'lucide-react';
import { Link } from 'react-router-dom';

import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/*
 * Shared building blocks for every page rendered inside AppLayout.
 * They carry the dashboard design (soft blue surfaces, rounded-2xl cards,
 * icon-circle stats, blue accents), so modules stay visually consistent.
 */

const SURFACE = 'rounded-2xl border-0 bg-white/80 shadow-[0_8px_30px_rgba(37,99,235,0.08)] backdrop-blur';

const ICON_TONES = {
    blue: 'bg-blue-100 text-blue-600',
    emerald: 'bg-emerald-100 text-emerald-600',
    violet: 'bg-violet-100 text-violet-600',
    orange: 'bg-orange-100 text-orange-500',
    amber: 'bg-amber-100 text-amber-600',
    red: 'bg-red-100 text-red-600',
};

const PILL_TONES = {
    blue: 'bg-blue-50 text-blue-700 ring-blue-600/20',
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    amber: 'bg-amber-50 text-amber-700 ring-amber-600/20',
    red: 'bg-red-50 text-red-700 ring-red-600/20',
    violet: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    slate: 'bg-slate-100 text-slate-700 ring-slate-500/20',
};

export function HeroIllustration() {
    return (
        <div className="pointer-events-none absolute -right-6 -top-10 hidden h-64 w-[26rem] md:block" aria-hidden="true">
            <div className="absolute inset-0 rounded-bl-[6rem] rounded-tl-[8rem] bg-gradient-to-br from-blue-200/70 to-blue-100/20" />
            <div className="absolute right-16 top-14 flex h-28 w-52 -rotate-6 items-end gap-2.5 rounded-2xl bg-white/90 px-5 pb-4 shadow-[0_20px_40px_rgba(37,99,235,0.25)]">
                <span className="h-6 w-4 rounded-sm bg-blue-400" />
                <span className="h-10 w-4 rounded-sm bg-blue-500" />
                <span className="h-14 w-4 rounded-sm bg-blue-500" />
                <span className="h-20 w-4 rounded-sm bg-blue-600" />
                <span className="ml-3 h-12 w-12 rounded-full bg-blue-500" />
            </div>
        </div>
    );
}

export function PageHeader({ eyebrow, title, description, actions, backTo, backLabel = 'Back', illustration = false }) {
    return (
        <section className="relative overflow-hidden py-2">
            {illustration && <HeroIllustration />}
            <div className="relative flex flex-wrap items-end justify-between gap-4">
                <div className="min-w-0">
                    {backTo && (
                        <Link
                            to={backTo}
                            className="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition-colors hover:text-blue-600"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            {backLabel}
                        </Link>
                    )}
                    {eyebrow && (
                        <span className="block w-fit rounded-full bg-blue-100 px-3 py-1 text-sm font-medium text-blue-600">
                            {eyebrow}
                        </span>
                    )}
                    <h1 className={cn('text-4xl font-bold tracking-tight text-slate-900 md:text-5xl', eyebrow && 'mt-3')}>
                        {title}
                    </h1>
                    {description && <p className="mt-2 max-w-xl text-base text-slate-600">{description}</p>}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
        </section>
    );
}

export function StatGrid({ children, className }) {
    return <div className={cn('grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4', className)}>{children}</div>;
}

export function StatCard({ title, value, icon: Icon, tone = 'blue', prefix, suffix, change, hint, onClick }) {
    const clickable = typeof onClick === 'function';

    return (
        <Card
            role={clickable ? 'button' : undefined}
            tabIndex={clickable ? 0 : undefined}
            onClick={onClick}
            onKeyDown={clickable ? (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    onClick();
                }
            } : undefined}
            className={cn(
                SURFACE,
                'flex flex-row items-center gap-4 p-5 transition-shadow focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/40',
                clickable && 'cursor-pointer hover:shadow-[0_8px_30px_rgba(37,99,235,0.16)]',
            )}
        >
            <div className={cn('flex h-14 w-14 shrink-0 items-center justify-center rounded-full', ICON_TONES[tone] ?? ICON_TONES.blue)}>
                {Icon && <Icon className="h-6 w-6" />}
            </div>
            <div className="min-w-0">
                <p className="text-sm text-muted-foreground">{title}</p>
                <p className="truncate text-2xl font-bold tracking-tight text-slate-900">
                    {prefix}{value}{suffix}
                </p>
                {change !== undefined && change !== null && (
                    <p className={cn('flex items-center gap-1 text-xs font-semibold', change >= 0 ? 'text-emerald-600' : 'text-red-600')}>
                        <ArrowUp className={cn('h-3 w-3', change < 0 && 'rotate-180')} />
                        {Math.abs(change)}%
                    </p>
                )}
                {hint && <p className="text-xs text-slate-500">{hint}</p>}
            </div>
        </Card>
    );
}

export function Panel({ icon: Icon, title, description, actions, footer, children, className }) {
    const hasHeader = Boolean(title || actions);

    return (
        <Card className={cn(SURFACE, 'gap-0 overflow-hidden py-0', className)}>
            {hasHeader && (
                <div className="flex flex-col gap-4 px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                        {title && (
                            <h2 className="flex items-center gap-2 text-lg font-semibold text-slate-900">
                                {Icon && <Icon className="h-5 w-5 shrink-0 text-blue-600" />}
                                {title}
                            </h2>
                        )}
                        {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            {children}
            {footer}
        </Card>
    );
}

export function TablePagination({ page, totalPages, total, pageSize, onPageChange, itemLabel = 'items' }) {
    const start = total === 0 ? 0 : (page - 1) * pageSize + 1;
    const end = Math.min(page * pageSize, total);

    return (
        <div className="flex flex-col gap-3 border-t border-slate-100 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
            <p className="text-sm text-muted-foreground">
                Showing {start}-{end} of {total} {itemLabel}
            </p>
            <div className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="rounded-lg"
                    disabled={page <= 1}
                    onClick={() => onPageChange(page - 1)}
                >
                    <ChevronLeft /> Previous
                </Button>
                <p className="text-sm text-muted-foreground">Page {page} of {totalPages}</p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="rounded-lg"
                    disabled={page >= totalPages}
                    onClick={() => onPageChange(page + 1)}
                >
                    Next <ChevronRight />
                </Button>
            </div>
        </div>
    );
}

export function StatusPill({ tone = 'slate', children, className }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium capitalize ring-1 ring-inset',
                PILL_TONES[tone] ?? PILL_TONES.slate,
                className,
            )}
        >
            <span className="h-1.5 w-1.5 rounded-full bg-current" />
            {children}
        </span>
    );
}

export function InitialsAvatar({ name = '', className }) {
    const initials = name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

    return (
        <div className={cn('flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blue-100 text-sm font-semibold text-blue-600', className)}>
            {initials || '?'}
        </div>
    );
}

export function SearchInput({ className, ...props }) {
    return (
        <div className={cn('relative w-full sm:w-72', className)}>
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <Input
                type="search"
                className="rounded-xl border-slate-200 bg-white pl-9 focus-visible:ring-blue-500/30 focus-visible:ring-offset-0"
                {...props}
            />
        </div>
    );
}

export function PrimaryButton({ className, ...props }) {
    return (
        <Button
            className={cn('rounded-xl bg-blue-600 text-white shadow-[0_8px_20px_rgba(37,99,235,0.25)] hover:bg-blue-700', className)}
            {...props}
        />
    );
}

/* ---------- Forms ---------- */

// For <Input> and similar controls inside FormField.
export const FIELD_INPUT_CLASS =
    'h-10 rounded-xl border-slate-200 bg-white text-slate-800 placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:ring-blue-500/20 focus-visible:ring-offset-0 aria-invalid:border-red-300 aria-invalid:focus-visible:ring-red-500/20';

/** A titled panel holding one group of form fields. */
export function FormSection({ icon, title, description, actions, children, className }) {
    return (
        <Panel icon={icon} title={title} description={description} actions={actions}>
            <div className={cn('border-t border-slate-100 p-6', className)}>{children}</div>
        </Panel>
    );
}

/** Label, control, then an error (or a hint when there is no error). */
export function FormField({ label, htmlFor, required, hint, error, children, className }) {
    return (
        <div className={cn('min-w-0', className)}>
            <label htmlFor={htmlFor} className="mb-2 block text-[13px] font-medium text-slate-700">
                {label}
                {required && <span className="ml-1 text-red-500">*</span>}
            </label>
            {children}
            {error ? (
                <p className="mt-1.5 text-xs text-red-500">{error}</p>
            ) : (
                hint && <p className="mt-1.5 text-xs text-slate-400">{hint}</p>
            )}
        </div>
    );
}

/** A value that is set for the user and shown in a form, not edited. */
export function ReadOnlyValue({ children, className }) {
    return (
        <div
            className={cn(
                'flex h-10 items-center rounded-xl border border-blue-100 bg-blue-50/60 px-3 text-sm font-medium text-slate-700',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** The bar at the bottom of a form page: a note on the left, buttons on the right. */
export function FormActions({ note, children }) {
    return (
        <Panel>
            <div className="flex flex-col-reverse gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">{note}</p>
                <div className="flex flex-wrap items-center gap-3">{children}</div>
            </div>
        </Panel>
    );
}

export function FormCheckbox({ className, ...props }) {
    return (
        <Checkbox
            className={cn(
                'border-slate-300 bg-white data-[state=checked]:border-blue-600 data-[state=checked]:bg-blue-600 data-[state=checked]:text-white',
                className,
            )}
            {...props}
        />
    );
}

/* ---------- Feedback ---------- */

const ALERT_TONES = {
    red: { box: 'bg-red-50 text-red-800 ring-red-600/15', icon: 'bg-red-100 text-red-600', Icon: CircleAlert },
    amber: { box: 'bg-amber-50 text-amber-800 ring-amber-600/15', icon: 'bg-amber-100 text-amber-600', Icon: TriangleAlert },
    blue: { box: 'bg-blue-50 text-blue-900 ring-blue-600/15', icon: 'bg-blue-100 text-blue-600', Icon: Info },
    emerald: { box: 'bg-emerald-50 text-emerald-800 ring-emerald-600/15', icon: 'bg-emerald-100 text-emerald-600', Icon: CircleCheck },
};

export function InlineAlert({ tone = 'blue', icon, title, children, className }) {
    const styles = ALERT_TONES[tone] ?? ALERT_TONES.blue;
    const Icon = icon ?? styles.Icon;

    return (
        <div className={cn('flex items-start gap-3 rounded-2xl p-4 ring-1 ring-inset', styles.box, className)}>
            <div className={cn('flex h-9 w-9 shrink-0 items-center justify-center rounded-full', styles.icon)}>
                <Icon className="h-5 w-5" />
            </div>
            <div className="min-w-0 self-center text-sm">
                {title && <p className="font-semibold">{title}</p>}
                {children && <div className={cn(title && 'mt-1 text-xs')}>{children}</div>}
            </div>
        </div>
    );
}

export function LoadingState({ label = 'Loading...' }) {
    return (
        <Panel>
            <div className="flex items-center justify-center gap-2 py-16 text-sm text-muted-foreground">
                <LoaderCircle className="h-4 w-4 animate-spin text-blue-600" />
                {label}
            </div>
        </Panel>
    );
}

/** The centred icon + message shown in an empty table or panel. */
export function EmptyState({ icon: Icon, title, description }) {
    return (
        <div className="py-16 text-center">
            {Icon && (
                <div className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-blue-500">
                    <Icon className="h-6 w-6" />
                </div>
            )}
            <p className="font-medium text-slate-700">{title}</p>
            {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
        </div>
    );
}
