import { BellRing, CalendarClock, ClipboardList, History, Plus, Save, Send, Undo2, Users, X } from 'lucide-react';
import { Fragment, useCallback, useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';

import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormCheckbox,
    FormField,
    FormSection,
    InlineAlert,
    LoadingState,
    PageHeader,
    Panel,
    PrimaryButton,
    StatCard,
    StatGrid,
    StatusPill,
} from '@/components/layout/page';
import { formatDateTime, timeAgo } from '@/components/supplierMail/mailParts';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppContext } from '@/context/AppContext';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

import { fetchSourcingReminders, saveSourcingReminderSchedule, sendSourcingRemindersNow } from './api';

// The days as the work week runs, Saturday first. `value` is the server's: 0 Sunday to 6 Saturday.
const DAYS = [
    { value: 6, short: 'Sat', name: 'Saturday' },
    { value: 0, short: 'Sun', name: 'Sunday' },
    { value: 1, short: 'Mon', name: 'Monday' },
    { value: 2, short: 'Tue', name: 'Tuesday' },
    { value: 3, short: 'Wed', name: 'Wednesday' },
    { value: 4, short: 'Thu', name: 'Thursday' },
    { value: 5, short: 'Fri', name: 'Friday' },
];

const plural = (count, noun) => `${count} ${noun}${count === 1 ? '' : 's'}`;

const sourcingUrl = (order) => `/order/${order.id}/sourcing`;

/** One order a merchandiser would be reminded of, as their email lists it: what it is, and what of its sourcing is still empty. */
function PendingOrder({ order }) {
    return (
        <li className="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-100">
            <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                <div className="min-w-0">
                    <Link to={sourcingUrl(order)} className="text-sm font-medium text-slate-900 hover:text-blue-600 hover:underline">
                        Style {order.style}
                        {order.item_name ? ` · ${order.item_name}` : ''}
                    </Link>
                    <p className="truncate text-xs text-slate-500">
                        {[`Order #${order.id}`, order.customer, order.buying_office].filter(Boolean).join(' · ')}
                    </p>
                </div>
                <span className="shrink-0 text-xs font-medium text-amber-700">
                    {order.filled} of {order.total} filled
                </span>
            </div>
            {order.missing.length > 0 && (
                <div className="mt-2 flex flex-wrap items-center gap-1.5">
                    <span className="text-xs text-slate-500">Missing:</span>
                    {order.missing.map((label) => (
                        <span key={label} className="rounded-md bg-white px-2 py-0.5 text-xs text-slate-700 ring-1 ring-inset ring-amber-200">
                            {label}
                        </span>
                    ))}
                </div>
            )}
        </li>
    );
}

/** The form compares in a fixed order, so a re-ordered list is not a change. */
const normalized = (schedule) => ({
    enabled: Boolean(schedule.enabled),
    times: [...schedule.times].sort(),
    days: [...schedule.days].sort(),
});

/**
 * Super Admin only. When merchandisers are emailed the orders whose sourcing
 * (fabric mill, down and zipper suppliers and prices) is not complete: on or
 * off, the times of day and the days of the week. Also who would be
 * reminded now, what was last sent, and "Send now".
 */
export default function SourcingReminders() {
    const { setPageTitle } = useAppContext();
    const [status, setStatus] = useState(null);
    const [form, setForm] = useState(null);
    const [errors, setErrors] = useState({});
    const [loadError, setLoadError] = useState('');
    const [isSaving, setIsSaving] = useState(false);
    const [confirmSend, setConfirmSend] = useState(false);
    const [isSending, setIsSending] = useState(false);

    useEffect(() => {
        setPageTitle('Sourcing Reminders');
    }, [setPageTitle]);

    const load = useCallback(async () => {
        try {
            const next = await fetchSourcingReminders();
            setStatus(next);
            setForm(next.schedule);
            setLoadError('');
        } catch (error) {
            setLoadError(error.message || 'Failed to load the sourcing reminders.');
        }
    }, []);

    useEffect(() => {
        load();
    }, [load]);

    const isDirty = useMemo(
        () => status && form && JSON.stringify(normalized(form)) !== JSON.stringify(normalized(status.schedule)),
        [status, form],
    );

    const change = (field, value) => {
        setForm((previous) => ({ ...previous, [field]: value }));
        setErrors((previous) => Object.fromEntries(Object.entries(previous).filter(([key]) => key !== field && !key.startsWith(`${field}.`))));
    };

    const toggleDay = (value) => change('days', form.days.includes(value) ? form.days.filter((day) => day !== value) : [...form.days, value]);

    const handleSave = async (event) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});

        try {
            const next = await saveSourcingReminderSchedule(form);
            setStatus(next);
            setForm(next.schedule);
            toast.success(next.schedule.enabled ? 'Schedule saved. Reminders will go out at the times set.' : 'Schedule saved. Reminders are off.', {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                toast.error(error.message || 'Failed to save the schedule.', { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSaving(false);
        }
    };

    const handleSend = async () => {
        setIsSending(true);

        try {
            const { run, ...next } = await sendSourcingRemindersNow();
            setStatus(next);
            if (run.merchandisers === 0) {
                toast.success('Every order has its sourcing: no reminder to send.', { style: { color: '#16a34a' } });
            } else if (run.failed > 0) {
                toast.warning(`Reminded ${run.sent} of ${plural(run.merchandisers, 'merchandiser')}; ${run.failed} could not be sent.`, {
                    style: { color: '#d97706' },
                });
            } else {
                toast.success(`Reminded ${plural(run.sent, 'merchandiser')} about ${plural(run.orders, 'order')}.`, { style: { color: '#16a34a' } });
            }
            setConfirmSend(false);
        } catch (error) {
            toast.error(error.message || 'Failed to send the reminders.', { style: { color: '#dc2626' } });
        } finally {
            setIsSending(false);
        }
    };

    if (!status) {
        return loadError ? <InlineAlert tone="red">{loadError}</InlineAlert> : <LoadingState label="Loading the sourcing reminders..." />;
    }

    const pendingOrders = status.pending.reduce((sum, row) => sum + row.orders, 0);
    const lastRun = status.last_run;
    const canAddTime = form.times.length < status.max_times;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Super Admin"
                title="Sourcing Reminders"
                description="Emails each merchandiser the orders they created whose fabric mill, down and zipper suppliers, prices or submitted FOB price are still empty, on the days and at the times you set."
                actions={
                    <Button variant="outline" className="h-10 rounded-xl" onClick={() => setConfirmSend(true)} disabled={isSending}>
                        <Send /> Send now
                    </Button>
                }
            />

            {loadError && <InlineAlert tone="red">{loadError}</InlineAlert>}

            {status.schedule.enabled && !status.scheduler_running && (
                <InlineAlert tone="amber" title="Scheduled tasks are not running">
                    Reminders will not go out on their own until they are. Start them on the{' '}
                    <Link to="/scheduler" className="font-medium underline">
                        Scheduler page
                    </Link>{' '}
                    (or with a cron job running schedule:run every minute).
                </InlineAlert>
            )}

            <StatGrid>
                <StatCard title="Orders Missing Sourcing" value={pendingOrders} icon={ClipboardList} tone="amber" />
                <StatCard title="Merchandisers to Remind" value={status.pending.length} icon={Users} tone="blue" />
                <StatCard
                    title="Next Reminder"
                    value={status.next_run_at ? timeAgo(status.next_run_at) : 'Off'}
                    hint={status.next_run_at ? formatDateTime(status.next_run_at) : 'Turn reminders on below.'}
                    icon={BellRing}
                    tone="violet"
                />
                <StatCard
                    title="Last Sent"
                    value={lastRun ? timeAgo(lastRun.at) : 'Never'}
                    hint={lastRun ? formatDateTime(lastRun.at) : undefined}
                    icon={History}
                    tone="emerald"
                />
            </StatGrid>

            <form onSubmit={handleSave} noValidate className="space-y-6">
                <FormSection
                    icon={CalendarClock}
                    title="Schedule"
                    description={`When the reminders go out, in ${status.timezone} time. Each merchandiser gets one email listing all their orders still missing sourcing, until every order is complete.`}
                    actions={
                        <StatusPill tone={status.schedule.enabled ? 'emerald' : 'slate'} className="normal-case">
                            {status.schedule.enabled ? 'On' : 'Off'}
                        </StatusPill>
                    }
                    className="space-y-6"
                >
                    <label className="flex cursor-pointer items-start gap-3 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100">
                        <FormCheckbox
                            checked={form.enabled}
                            onCheckedChange={(checked) => change('enabled', checked === true)}
                            disabled={isSaving}
                            className="mt-0.5"
                        />
                        <span>
                            <span className="block text-sm font-medium text-slate-800">Send reminders automatically</span>
                            <span className="block text-xs text-slate-500">
                                Off: nothing goes out on its own. “Send now” still works.
                            </span>
                        </span>
                    </label>

                    <FormField
                        label="Times of day"
                        required
                        error={firstError(errors, 'times')}
                        hint={`Up to ${status.max_times} times a day.`}
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            {form.times.map((time, index) => (
                                <div key={index} className="flex items-center gap-1">
                                    <Input
                                        type="time"
                                        value={time}
                                        onChange={(event) => change('times', form.times.map((value, i) => (i === index ? event.target.value : value)))}
                                        aria-label={`Time ${index + 1}`}
                                        aria-invalid={Boolean(errors[`times.${index}`])}
                                        className={cn(FIELD_INPUT_CLASS, 'w-36')}
                                        disabled={isSaving}
                                        required
                                    />
                                    {form.times.length > 1 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            className="rounded-full text-slate-400 hover:text-red-600"
                                            onClick={() => change('times', form.times.filter((_, i) => i !== index))}
                                            aria-label={`Remove ${time || 'this time'}`}
                                            disabled={isSaving}
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </div>
                            ))}
                            {canAddTime && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="h-10 rounded-xl"
                                    onClick={() => change('times', [...form.times, ''])}
                                    disabled={isSaving}
                                >
                                    <Plus /> Add time
                                </Button>
                            )}
                        </div>
                    </FormField>

                    <FormField label="Days" required error={firstError(errors, 'days')}>
                        <div className="flex flex-wrap gap-2" role="group" aria-label="Days of the week">
                            {DAYS.map((day) => {
                                const on = form.days.includes(day.value);

                                return (
                                    <button
                                        key={day.value}
                                        type="button"
                                        aria-pressed={on}
                                        title={day.name}
                                        onClick={() => toggleDay(day.value)}
                                        disabled={isSaving}
                                        className={cn(
                                            'h-10 min-w-14 rounded-xl px-3 text-sm font-medium ring-1 ring-inset transition',
                                            on ? 'bg-blue-600 text-white ring-blue-600' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50',
                                        )}
                                    >
                                        {day.short}
                                    </button>
                                );
                            })}
                        </div>
                    </FormField>
                </FormSection>

                <FormActions
                    note={
                        status.saved_at
                            ? `Last saved ${formatDateTime(status.saved_at)}${status.saved_by?.name ? ` by ${status.saved_by.name}` : ''}. Scheduled reminders come from whoever saved it last.`
                            : 'Not saved yet: reminders are off.'
                    }
                >
                    <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={() => { setForm(status.schedule); setErrors({}); }} disabled={isSaving || !isDirty}>
                        <Undo2 /> Discard
                    </Button>
                    <PrimaryButton type="submit" className="h-10 px-5" disabled={isSaving || !isDirty}>
                        <Save /> {isSaving ? 'Saving...' : 'Save Schedule'}
                    </PrimaryButton>
                </FormActions>
            </form>

            <Panel
                icon={Users}
                title="Who gets a reminder now"
                description="Merchandisers with orders still missing any sourcing value, and each such order with what is still empty. Open a style to fill in its sourcing."
            >
                {status.pending.length === 0 ? (
                    <p className="border-t border-slate-100 px-6 py-8 text-center text-sm text-slate-500">Every order has its sourcing. Nobody would be reminded.</p>
                ) : (
                    <ul className="divide-y divide-slate-100 border-t border-slate-100">
                        {status.pending.map(({ merchandiser, orders, order_list: orderList = [] }) => (
                            <li key={merchandiser.id} className="px-6 py-4">
                                <div className="flex items-center justify-between gap-4">
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-slate-900">{merchandiser.name}</p>
                                        <p className="truncate text-xs text-slate-500">{merchandiser.email || 'No email address: cannot be reminded'}</p>
                                    </div>
                                    <StatusPill tone="amber" className="shrink-0 normal-case">
                                        {plural(orders, 'order')}
                                    </StatusPill>
                                </div>
                                {orderList.length > 0 && (
                                    <ul className="mt-3 space-y-2">
                                        {orderList.map((order) => (
                                            <PendingOrder key={order.id} order={order} />
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            {lastRun && (
                <Panel
                    icon={History}
                    title="Last sent"
                    description={`${formatDateTime(lastRun.at)} · ${lastRun.trigger === 'schedule' ? 'by the schedule' : 'sent now'}${lastRun.by?.name ? `, from ${lastRun.by.name}` : ''}`}
                    actions={
                        <StatusPill tone={lastRun.failed > 0 ? 'amber' : 'emerald'} className="normal-case">
                            {lastRun.merchandisers === 0 ? 'Nothing to send' : `${lastRun.sent} sent${lastRun.failed ? `, ${lastRun.failed} failed` : ''}`}
                        </StatusPill>
                    }
                >
                    {(lastRun.results ?? []).length > 0 && (
                        <ul className="divide-y divide-slate-100 border-t border-slate-100">
                            {lastRun.results.map((result, index) => (
                                <li key={index} className="px-6 py-3 text-sm">
                                    <div className="flex items-center justify-between gap-4">
                                        <span className="min-w-0 truncate text-slate-800">
                                            {result.to}
                                            {result.email && <span className="text-slate-500"> · {result.email}</span>}
                                        </span>
                                        <span className={cn('shrink-0 text-xs font-medium', result.sent ? 'text-emerald-700' : 'text-red-600')}>
                                            {plural(result.orders, 'order')} · {result.sent ? 'Sent' : 'Not sent'}
                                        </span>
                                    </div>
                                    {/* Which orders the email listed; runs from before this was recorded have only the count. */}
                                    {result.order_list?.length > 0 && (
                                        <p className="mt-1 text-xs text-slate-500">
                                            {result.order_list.map((order, i) => (
                                                <Fragment key={order.id}>
                                                    {i > 0 && ', '}
                                                    <Link to={sourcingUrl(order)} className="hover:text-blue-600 hover:underline">
                                                        Style {order.style}
                                                    </Link>
                                                </Fragment>
                                            ))}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            )}

            <AlertDialog open={confirmSend} onOpenChange={(open) => !open && !isSending && setConfirmSend(false)}>
                <AlertDialogContent className="rounded-2xl">
                    <AlertDialogHeader>
                        <AlertDialogTitle>Send the reminders now?</AlertDialogTitle>
                        <AlertDialogDescription>
                            {status.pending.length === 0
                                ? 'Every order has its sourcing, so nobody would be emailed.'
                                : `${plural(status.pending.length, 'merchandiser')} will be emailed about ${plural(pendingOrders, 'order')} still missing sourcing, from your address.`}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={isSending}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={isSending}
                            onClick={(event) => {
                                // Keep the dialog open until the request finishes.
                                event.preventDefault();
                                handleSend();
                            }}
                        >
                            {isSending ? 'Sending...' : 'Send now'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
