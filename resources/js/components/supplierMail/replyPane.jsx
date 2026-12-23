import { Download, Paperclip } from 'lucide-react';
import { useMemo, useState } from 'react';

import { InitialsAvatar } from '@/components/layout/page';
import { formatFileSize } from '@/components/order/orderOptions';
import { PaneHeader, addressList, formatDateTime, splitQuoted } from '@/components/supplierMail/mailParts';
import { supplierReplyFileUrl } from '@/pages/Order/api';

/**
 * The right pane of the Inbox: one reply (or other email), with the earlier emails it quotes
 * folded away, and its files to download. `email` is the sent email it
 * answers ({ id, subject, created_at }), opened in the Sent folder through
 * onOpenEmail. `fileUrl(reply, index)` is where a file downloads from; by
 * default, through the order page `orderId`. `children` show under the
 * message, in the same scroll (the Email page puts the reply form there).
 */
export default function ReplyPane({ orderId, reply, email, onOpenEmail, composeButton, fileUrl, children }) {
    const urlOf = fileUrl ?? ((item, index) => supplierReplyFileUrl(orderId, item.id, index));
    const { main, quoted } = useMemo(() => splitQuoted(reply.body || ''), [reply.body]);
    const [showQuoted, setShowQuoted] = useState(false);
    const sender = reply.from_name || reply.from_address;

    return (
        <>
            <PaneHeader>
                <span className="text-sm font-medium text-slate-500">{reply.order_supplier_email_id ? 'Reply' : 'Email'}</span>
                {composeButton}
            </PaneHeader>

            <div className="flex items-start gap-3 border-b border-slate-200 p-4">
                <InitialsAvatar name={sender} />
                <div className="min-w-0 flex-1 space-y-0.5">
                    <p className="truncate font-semibold text-slate-900">{sender}</p>
                    <p className="truncate text-xs font-medium text-slate-700">{reply.subject}</p>
                    <p className="text-xs text-slate-500">
                        <span className="text-slate-400">From:</span> {addressList([{ email: reply.from_address, name: reply.from_name }])}
                    </p>
                    {reply.to?.length > 0 && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">To:</span> {addressList(reply.to)}
                        </p>
                    )}
                    {reply.cc?.length > 0 && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">Cc:</span> {addressList(reply.cc)}
                        </p>
                    )}
                    {email && (
                        <p className="text-xs text-slate-500">
                            <span className="text-slate-400">In reply to:</span>{' '}
                            <button type="button" onClick={() => onOpenEmail(email.id)} className="font-medium text-blue-600 hover:underline">
                                {email.subject}
                            </button>{' '}
                            · sent {formatDateTime(email.created_at)}
                        </p>
                    )}
                </div>
                <span className="shrink-0 text-xs text-slate-500">{formatDateTime(reply.received_at)}</span>
            </div>

            <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                <p className="whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-800">{main || '(No message)'}</p>

                {quoted && (
                    <div>
                        <button
                            type="button"
                            onClick={() => setShowQuoted((shown) => !shown)}
                            className="rounded-md border border-slate-200 px-2 py-0.5 text-xs font-medium text-slate-500 hover:bg-slate-50 hover:text-slate-700"
                            aria-expanded={showQuoted}
                        >
                            {showQuoted ? 'Hide earlier messages' : '••• Show earlier messages'}
                        </button>
                        {showQuoted && (
                            <p className="mt-3 whitespace-pre-wrap break-words border-l-2 border-slate-200 pl-3 text-sm leading-relaxed text-slate-500">
                                {quoted}
                            </p>
                        )}
                    </div>
                )}

                {reply.attachments?.length > 0 && (
                    <div className="border-t border-slate-100 pt-4">
                        <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Attached files</p>
                        <ul className="space-y-1.5">
                            {reply.attachments.map((file) => (
                                <li key={file.index}>
                                    <a
                                        href={urlOf(reply, file.index)}
                                        download={file.name}
                                        className="group flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                                    >
                                        <Paperclip className="h-4 w-4 shrink-0 text-slate-400" />
                                        <span className="min-w-0 truncate">{file.name}</span>
                                        {file.size ? <span className="shrink-0 text-xs text-slate-400">{formatFileSize(file.size)}</span> : null}
                                        <Download className="ml-auto h-4 w-4 shrink-0 text-slate-400 group-hover:text-blue-600" />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {children}
            </div>
        </>
    );
}
