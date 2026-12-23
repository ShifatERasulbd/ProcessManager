import { CalendarClock, Loader2, Play, Square, Terminal } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PageHeader, Panel, PrimaryButton, StatusPill } from '@/components/layout/page';
import { formatDateTime, timeAgo } from '@/components/supplierMail/mailParts';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';

import { fetchSchedulerStatus, startScheduler, stopScheduler } from './api';

// While the page is open, the status is refreshed this often.
const STATUS_REFRESH_MS = 15 * 1000;

function Detail({ label, children }) {
    return (
        <div className="grid gap-1 py-3 sm:grid-cols-[180px_minmax(0,1fr)] sm:gap-4">
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="min-w-0 break-words text-sm text-slate-900">{children}</dd>
        </div>
    );
}

/** "13 Dec 2026, 4:05 PM by Boss" */
const whenBy = (at, by) => `${formatDateTime(at)}${by?.name ? ` by ${by.name}` : ''}`;

/**
 * Super Admin only. Starts and stops "php artisan schedule:work" on the server,
 * which runs the app's scheduled tasks (such as reading supplier replies from
 * the mailbox every two minutes) when there is no terminal to run it from.
 */
export default function Scheduler() {
    const { setPageTitle } = useAppContext();
    const [status, setStatus] = useState(null);
    const [loadError, setLoadError] = useState('');
    const [action, setAction] = useState(null); // 'start' | 'stop' while one is in progress

    useEffect(() => {
        setPageTitle('Scheduler');
    }, [setPageTitle]);

    const refresh = useCallback(async () => {
        try {
            setStatus(await fetchSchedulerStatus());
            setLoadError('');
        } catch (error) {
            setLoadError(error.message || 'Failed to load the scheduler status.');
        }
    }, []);

    useEffect(() => {
        refresh();
        const timer = setInterval(refresh, STATUS_REFRESH_MS);
        return () => clearInterval(timer);
    }, [refresh]);

    const run = async (which) => {
        setAction(which);

        try {
            const next = await (which === 'start' ? startScheduler() : stopScheduler());
            setStatus(next);
            toast.success(which === 'start' ? 'The scheduler is running.' : 'The scheduler is stopped.', { style: { color: '#16a34a' } });
        } catch (error) {
            // A refusal still comes with the current status.
            if (error.payload && 'running' in error.payload) {
                setStatus(error.payload);
            }
            toast.error(error.message || `Failed to ${which} the scheduler.`, { style: { color: '#dc2626' } });
        } finally {
            setAction(null);
        }
    };

    if (!status && !loadError) {
        return <LoadingState label="Loading the scheduler..." />;
    }

    const worker = status?.worker;
    const running = Boolean(status?.running);
    // It was started here, never stopped here, and is gone: the host or a restart ended it.
    const endedUnexpectedly = Boolean(worker && !running && !worker.stopped_at);

    let pill = <StatusPill tone="slate">Not started</StatusPill>;
    if (running) {
        pill = <StatusPill tone="emerald">Running</StatusPill>;
    } else if (endedUnexpectedly) {
        pill = <StatusPill tone="amber">Stopped unexpectedly</StatusPill>;
    } else if (worker) {
        pill = <StatusPill tone="slate">Stopped</StatusPill>;
    }

    const button = running ? (
        <Button
            type="button"
            variant="outline"
            className="rounded-xl border-red-200 text-red-600 hover:bg-red-50 hover:text-red-700"
            onClick={() => run('stop')}
            disabled={action !== null}
        >
            {action === 'stop' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Square className="h-4 w-4" />}
            {action === 'stop' ? 'Stopping...' : 'Stop scheduler'}
        </Button>
    ) : (
        <PrimaryButton type="button" onClick={() => run('start')} disabled={action !== null || !status || Boolean(status.cannot_start)}>
            {action === 'start' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Play className="h-4 w-4" />}
            {action === 'start' ? 'Starting...' : 'Run schedule:work'}
        </PrimaryButton>
    );

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Super Admin"
                title="Scheduler"
                description="Runs the app's scheduled tasks, such as reading supplier replies from the mailbox every two minutes and the sourcing reminders at the times set on the Sourcing Reminders page."
                actions={button}
            />

            {loadError && <InlineAlert tone="red">{loadError}</InlineAlert>}

            {status?.cannot_start && !running && (
                <InlineAlert tone="red" title="The scheduler cannot be started from here">
                    {status.cannot_start}
                </InlineAlert>
            )}

            {endedUnexpectedly && (
                <InlineAlert tone="amber" title="The scheduler stopped on its own">
                    It was started {whenBy(worker.started_at, worker.started_by)} and is no longer running. The host may have ended it, or
                    the server restarted. Check its output below, then start it again.
                </InlineAlert>
            )}

            {status?.runs_elsewhere && (
                <InlineAlert tone="blue" title="Scheduled tasks are already running">
                    They last ran {timeAgo(status.last_run_at)}, started from somewhere else, probably a cron job. Starting the scheduler here
                    as well would run every task twice.
                </InlineAlert>
            )}

            {status && (
                <Panel icon={CalendarClock} title="Status" actions={pill}>
                    <dl className="divide-y divide-slate-100 border-t border-slate-100 px-6">
                        <Detail label="Command">
                            <code className="rounded bg-slate-100 px-1.5 py-0.5 text-[13px]">{status.command}</code>
                        </Detail>
                        <Detail label="PHP program">
                            {status.php_binary ? <code className="text-[13px]">{status.php_binary}</code> : 'Not found'}
                        </Detail>
                        {worker && (
                            <Detail label={running ? 'Running since' : 'Started'}>
                                {whenBy(worker.started_at, worker.started_by)}
                                <span className="text-slate-500"> · process {worker.pid}</span>
                            </Detail>
                        )}
                        {worker?.stopped_at && <Detail label="Stopped">{whenBy(worker.stopped_at, worker.stopped_by)}</Detail>}
                        <Detail label="Tasks last ran">
                            {status.last_run_at ? (
                                <>
                                    {timeAgo(status.last_run_at)}
                                    <span className="text-slate-500"> · {formatDateTime(status.last_run_at)}</span>
                                </>
                            ) : (
                                'Never'
                            )}
                        </Detail>
                    </dl>
                </Panel>
            )}

            {status && (
                <Panel icon={Terminal} title="Output" description="The last lines schedule:work wrote, newest at the bottom. Cleared at each start.">
                    <pre className="max-h-80 overflow-auto border-t border-slate-100 bg-slate-950 px-6 py-4 text-xs leading-relaxed text-slate-100">
                        {status.log || 'Nothing yet.'}
                    </pre>
                </Panel>
            )}

            {status?.cron && (
                <p className="text-xs text-slate-500">
                    Some hosts end programs that run for a long time. If the scheduler keeps stopping, add this cron job in your hosting panel
                    instead, and leave the scheduler stopped here:{' '}
                    <code className="break-all rounded bg-slate-100 px-1.5 py-0.5 text-slate-700">{status.cron}</code>
                </p>
            )}
        </div>
    );
}
