import { useState } from 'react';

import { CardList, ListToolbar, Tag, plural, recipientNames, timeAgo } from '@/components/supplierMail/mailParts';
import { cn } from '@/lib/utils';

const TABS = [
    { value: 'all', label: 'All' },
    { value: 'failed', label: 'Failed' },
];

/**
 * The middle pane of the Sent folder: the emails this order was sent in,
 * newest first. `replyCounts` maps an email id to its number of replies.
 */
export default function SentList({ emails, replyCounts = new Map(), selectedId, onSelect, isLoading, loadError }) {
    const [tab, setTab] = useState('all');
    const [search, setSearch] = useState('');

    const query = search.trim().toLowerCase();
    const shown = emails.filter(
        (email) =>
            (tab === 'all' || email.status === 'failed') &&
            (!query ||
                [
                    ...(email.recipients ?? []).flatMap((recipient) => [recipient.name, recipient.email]),
                    ...(email.cc ?? []),
                    ...(email.bcc ?? []),
                    email.subject,
                    email.message,
                ].some((value) => (value || '').toLowerCase().includes(query))),
    );

    let empty = null;
    if (isLoading) {
        empty = 'Loading sent emails...';
    } else if (loadError) {
        empty = loadError;
    } else if (emails.length === 0) {
        empty = 'Nothing sent yet. Pick suppliers in the Suppliers folder to email this order.';
    } else if (shown.length === 0) {
        empty = tab === 'failed' && !query ? 'No failed emails.' : 'No emails match your search.';
    }

    return (
        <>
            <ListToolbar search={search} onSearch={setSearch} tabs={TABS} tab={tab} onTab={setTab} />

            <CardList empty={empty}>
                {shown.map((email) => (
                    <SentCard
                        key={email.id}
                        email={email}
                        replyCount={replyCounts.get(email.id) ?? 0}
                        selected={selectedId === email.id}
                        onSelect={() => onSelect(email.id)}
                    />
                ))}
            </CardList>
        </>
    );
}

/** One sent email in a list. `tags` are shown after the built-in ones. */
export function SentCard({ email, replyCount = 0, selected, onSelect, tags = null }) {
    const failed = email.status === 'failed';
    const files = email.attachments?.length ?? 0;

    return (
        <button
            type="button"
            onClick={onSelect}
            className={cn(
                'flex w-full flex-col gap-1.5 rounded-lg border p-3 text-left text-sm transition-colors',
                selected ? 'border-slate-300 bg-slate-100' : 'border-slate-200 hover:bg-slate-50',
            )}
        >
            <div className="flex w-full items-center gap-2">
                <span className="truncate font-semibold text-slate-900">{recipientNames(email.recipients)}</span>
                {failed && <span className="h-2 w-2 shrink-0 rounded-full bg-red-500" aria-hidden />}
                <span className="ml-auto shrink-0 text-xs text-slate-500">{timeAgo(email.created_at)}</span>
            </div>
            <p className="truncate text-xs font-medium text-slate-700">{email.subject}</p>
            <p className="line-clamp-2 text-xs text-slate-500">{email.message}</p>
            <div className="flex flex-wrap gap-1.5">
                <Tag tone={failed ? 'red' : 'dark'}>{failed ? 'failed' : 'sent'}</Tag>
                {(email.recipients?.length ?? 0) > 1 && <Tag>{plural(email.recipients.length, 'recipient')}</Tag>}
                {email.cc?.length > 0 && <Tag>{`cc ${email.cc.length}`}</Tag>}
                {files > 0 && <Tag>{plural(files, 'file')}</Tag>}
                {replyCount > 0 && <Tag tone="blue">{plural(replyCount, 'reply', 'replies')}</Tag>}
                {tags}
            </div>
        </button>
    );
}
