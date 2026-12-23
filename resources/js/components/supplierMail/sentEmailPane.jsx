import { MessageSquareReply, Paperclip, Redo2 } from 'lucide-react';

import { InitialsAvatar, InlineAlert } from '@/components/layout/page';
import { PaneHeader, addressList, formatDateTime, plural, recipientNames, splitQuoted } from '@/components/supplierMail/mailParts';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * The right pane of the Sent folder: one sent email as it went out, with the
 * replies to it (opened in the Inbox through onOpenReply).
 * "Send again" copies it into a new email (see onSendAgain).
 */
export default function SentEmailPane({ email, replies = [], onOpenReply, onSendAgain, canSend, composeButton }) {
    const failed = email.status === 'failed';
    const firstRecipient = email.recipients?.[0];

    return (
        <>
            <PaneHeader>
                <span className="text-sm font-medium text-slate-500">{failed ? 'Not delivered' : 'Sent email'}</span>
                <div className="flex items-center gap-2">
                    {canSend && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="rounded-lg text-slate-600 hover:bg-slate-100"
                            onClick={() => onSendAgain(email)}
                        >
                            <Redo2 className="h-4 w-4" /> Send again
                        </Button>
                    )}
                    {composeButton}
                </div>
            </PaneHeader>

            <div className="flex items-start gap-3 border-b border-slate-200 p-4">
                <InitialsAvatar name={firstRecipient?.name || firstRecipient?.email || '?'} />
                <div className="min-w-0 flex-1 space-y-0.5">
                    <p className="truncate font-semibold text-slate-900">{recipientNames(email.recipients)}</p>
                    <p className="truncate text-xs font-medium text-slate-700">{email.subject}</p>
                    {email.from_address && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">From:</span>{' '}
                            {email.sender?.name ? `${email.sender.name} <${email.from_address}>` : email.from_address}
                        </p>
                    )}
                    <p className="text-xs text-slate-500">
                        <span className="text-slate-400">To:</span> {addressList(email.recipients ?? [])}
                    </p>
                    {email.cc?.length > 0 && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">Cc:</span> {email.cc.join(', ')}
                        </p>
                    )}
                    {email.bcc?.length > 0 && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">Bcc:</span> {email.bcc.join(', ')}
                        </p>
                    )}
                    {/* Emails saved before From was recorded only know who sent them. */}
                    {!email.from_address && email.sender?.name && <p className="text-xs text-slate-500">Sent by {email.sender.name}</p>}
                </div>
                <span className="shrink-0 text-xs text-slate-500">{formatDateTime(email.created_at)}</span>
            </div>

            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                {failed && (
                    <InlineAlert tone="red" title="The mail server did not accept this email">
                        {email.error || 'No reason was given.'} Use Send again to retry.
                    </InlineAlert>
                )}

                {replies.length > 0 && (
                    <div className="rounded-xl border border-blue-100 bg-blue-50/50 p-3">
                        <p className="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-blue-700">
                            <MessageSquareReply className="h-4 w-4" /> {plural(replies.length, 'reply', 'replies')}
                        </p>
                        <ul className="space-y-1">
                            {replies.map((reply) => (
                                <li key={reply.id}>
                                    <button
                                        type="button"
                                        onClick={() => onOpenReply(reply)}
                                        className="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm hover:bg-white"
                                    >
                                        <span className={cn('shrink-0 text-slate-900', !reply.read_at && 'font-semibold')}>
                                            {reply.from_name || reply.from_address}
                                        </span>
                                        <span className="min-w-0 flex-1 truncate text-xs text-slate-500">{splitQuoted(reply.body).main}</span>
                                        <span className="shrink-0 text-xs text-slate-500">{formatDateTime(reply.received_at)}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <p className="whitespace-pre-wrap text-sm leading-relaxed text-slate-800">{email.message}</p>

                {email.attachments?.length > 0 && (
                    <div className="border-t border-slate-100 pt-4">
                        <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Attached files</p>
                        <ul className="space-y-1.5">
                            {email.attachments.map((name) => (
                                <li key={name} className="flex items-center gap-2 text-sm text-slate-700">
                                    <Paperclip className="h-4 w-4 shrink-0 text-slate-400" />
                                    <span className="truncate">{name}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </>
    );
}
