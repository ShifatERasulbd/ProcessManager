import { RefreshCw } from 'lucide-react';
import { useState } from 'react';

import { CardList, ListToolbar, Tag, plural, splitQuoted, timeAgo } from '@/components/supplierMail/mailParts';
import { cn } from '@/lib/utils';

const countUnread = (list) => list.filter((reply) => !reply.read_at).length;

/**
 * The middle pane of the Inbox folder: what reached the company mailbox,
 * newest first, unread in bold. "This order" holds replies to this order's
 * emails; "Other" holds mail answering no order email. Refresh asks the
 * server to read the mailbox.
 */
export default function InboxList({ replies, otherMail = [], selectedId, onSelect, loadError, checkError, isChecking, lastChecked, onRefresh }) {
    const [tab, setTab] = useState('order');
    const [search, setSearch] = useState('');

    const tabs = [
        { value: 'order', label: countUnread(replies) > 0 ? `This order · ${countUnread(replies)}` : 'This order' },
        { value: 'other', label: countUnread(otherMail) > 0 ? `Other · ${countUnread(otherMail)}` : 'Other' },
    ];
    const list = tab === 'order' ? replies : otherMail;

    const query = search.trim().toLowerCase();
    const shown = list.filter(
        (reply) =>
            !query ||
            [reply.from_name, reply.from_address, reply.subject, reply.body, ...(reply.attachments ?? []).map((file) => file.name)].some(
                (value) => (value || '').toLowerCase().includes(query),
            ),
    );

    let empty = null;
    if (loadError) {
        empty = loadError;
    } else if (list.length === 0 && isChecking) {
        empty = 'Checking the mailbox...';
    } else if (list.length === 0) {
        empty =
            tab === 'order'
                ? 'No replies yet. When a supplier answers an email about this order, it shows up here.'
                : 'Nothing else in the mailbox. Emails to the supply mailbox that answer no order email show up here.';
    } else if (shown.length === 0) {
        empty = 'No emails match your search.';
    }

    let status = '';
    if (isChecking) {
        status = 'Checking the mailbox...';
    } else if (lastChecked) {
        status = `Checked ${timeAgo(lastChecked)}`;
    }

    return (
        <>
            <ListToolbar search={search} onSearch={setSearch} tabs={tabs} tab={tab} onTab={setTab} />

            <div className="-mt-1 flex items-center gap-2 px-4 pb-2 text-xs">
                <span className={cn('min-w-0 flex-1 truncate', checkError ? 'text-amber-700' : 'text-slate-500')} title={checkError || undefined}>
                    {checkError || status}
                </span>
                <button
                    type="button"
                    onClick={onRefresh}
                    disabled={isChecking}
                    className="inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-1 font-medium text-slate-600 hover:bg-slate-100 hover:text-blue-600 disabled:opacity-50"
                >
                    <RefreshCw className={cn('h-3.5 w-3.5', isChecking && 'animate-spin')} /> Refresh
                </button>
            </div>

            <CardList empty={empty}>
                {shown.map((reply) => (
                    <ReplyCard key={reply.id} reply={reply} selected={selectedId === reply.id} onSelect={onSelect} />
                ))}
            </CardList>
        </>
    );
}

/** One received email in a list, unread in bold. `tags` are shown after "new" and the file count. */
export function ReplyCard({ reply, selected, onSelect, tags = null }) {
    const unread = !reply.read_at;
    const files = reply.attachments?.length ?? 0;

    return (
        <button
            type="button"
            onClick={() => onSelect(reply)}
            className={cn(
                'flex w-full flex-col gap-1.5 rounded-lg border p-3 text-left text-sm transition-colors',
                selected ? 'border-slate-300 bg-slate-100' : 'border-slate-200 hover:bg-slate-50',
            )}
        >
            <div className="flex w-full items-center gap-2">
                <span className={cn('truncate text-slate-900', unread ? 'font-bold' : 'font-semibold')}>
                    {reply.from_name || reply.from_address}
                </span>
                {unread && <span className="h-2 w-2 shrink-0 rounded-full bg-blue-600" aria-label="Unread" />}
                <span className={cn('ml-auto shrink-0 text-xs', unread ? 'font-medium text-blue-700' : 'text-slate-500')}>
                    {timeAgo(reply.received_at)}
                </span>
            </div>
            <p className={cn('truncate text-xs', unread ? 'font-semibold text-slate-900' : 'font-medium text-slate-700')}>{reply.subject}</p>
            <p className="line-clamp-2 text-xs text-slate-500">{splitQuoted(reply.body).main}</p>
            {(unread || files > 0 || tags) && (
                <div className="flex flex-wrap gap-1.5">
                    {unread && <Tag tone="blue">new</Tag>}
                    {files > 0 && <Tag>{plural(files, 'file')}</Tag>}
                    {tags}
                </div>
            )}
        </button>
    );
}
