import { Reply, ReplyAll, Send, Trash2 } from 'lucide-react';
import { useEffect, useRef } from 'react';

import { FIELD_INPUT_CLASS, InlineAlert, PrimaryButton } from '@/components/layout/page';
import AttachmentsField, { MAX_ATTACHMENT_BYTES, attachmentBytes } from '@/components/supplierMail/attachmentsField';
import RecipientInput from '@/components/supplierMail/recipientInput';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { firstError } from '@/lib/form-errors';

const NO_ORDER_FILES = [];
const NO_PICKED_FILES = new Set();

/**
 * The form for answering an Inbox email, shown under it. The page owns the
 * draft ({ mode, to, cc, showCc, subject, message, uploads, errors,
 * requestError, isSending }); this renders it and reports changes through
 * onChange(changes). The server quotes the email under the message.
 */
export default function ReplyComposer({ draft, senderName, fromEmail, onChange, onDiscard, onSubmit }) {
    const formRef = useRef(null);
    const messageRef = useRef(null);
    const { errors, isSending } = draft;

    // Opening the form brings it into view, ready to type.
    useEffect(() => {
        formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        messageRef.current?.focus({ preventScroll: true });
    }, []);

    const withoutKey = (key) => Object.fromEntries(Object.entries(errors).filter(([name]) => name !== key && !name.startsWith(`${key}.`)));

    const chipsFor = (field) =>
        draft[field].map((address) => ({
            key: `${field}-${address}`,
            label: address,
            onRemove: () => onChange({ [field]: draft[field].filter((item) => item !== address) }),
        }));

    // Someone in To does not need a copy as well.
    const addTo = (addresses) =>
        onChange({
            to: [...new Set([...draft.to, ...addresses])],
            cc: draft.cc.filter((address) => !addresses.includes(address)),
            errors: withoutKey('to'),
        });

    const addCc = (addresses) =>
        onChange({ cc: [...new Set([...draft.cc, ...addresses.filter((address) => !draft.to.includes(address))])], errors: withoutKey('cc') });

    const addUploads = (files) => {
        const keys = new Set(draft.uploads.map((upload) => upload.key));
        const added = files
            .map((file) => ({ key: `${file.name}-${file.size}-${file.lastModified}`, file }))
            .filter((upload) => !keys.has(upload.key));
        onChange({ uploads: [...draft.uploads, ...added], errors: withoutKey('files') });
    };

    const isOverLimit = attachmentBytes(NO_ORDER_FILES, NO_PICKED_FILES, draft.uploads) > MAX_ATTACHMENT_BYTES;
    const Icon = draft.mode === 'all' ? ReplyAll : Reply;

    return (
        <form ref={formRef} onSubmit={onSubmit} noValidate className="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-2">
                <span className="flex min-w-0 items-center gap-2 text-sm font-semibold text-slate-800">
                    <Icon className="h-4 w-4 shrink-0 text-blue-600" />
                    <span className="truncate">
                        {draft.mode === 'all' ? 'Reply all' : 'Reply'} to {senderName}
                    </span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="rounded-lg text-slate-600 hover:bg-red-50 hover:text-red-600"
                    onClick={onDiscard}
                    disabled={isSending}
                >
                    <Trash2 className="h-4 w-4" /> Discard
                </Button>
            </div>

            <div className="space-y-3 p-4">
                {draft.requestError && <InlineAlert tone="red">{draft.requestError}</InlineAlert>}

                <RecipientInput
                    id="reply-to"
                    label="To"
                    chips={chipsFor('to')}
                    onAdd={addTo}
                    placeholder="Type email addresses"
                    error={firstError(errors, 'to')}
                    disabled={isSending}
                    trailing={
                        !draft.showCc && (
                            <button
                                type="button"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    onChange({ showCc: true });
                                }}
                                className="shrink-0 pt-1 text-sm font-medium text-slate-500 hover:text-blue-600"
                            >
                                Cc
                            </button>
                        )
                    }
                />

                {draft.showCc && (
                    <RecipientInput
                        id="reply-cc"
                        label="Cc"
                        chips={chipsFor('cc')}
                        onAdd={addCc}
                        placeholder="Type email addresses to copy"
                        error={firstError(errors, 'cc')}
                        disabled={isSending}
                    />
                )}

                <div>
                    <Input
                        value={draft.subject}
                        onChange={(event) => onChange({ subject: event.target.value, errors: withoutKey('subject') })}
                        placeholder="Subject"
                        maxLength={255}
                        aria-label="Subject"
                        aria-invalid={Boolean(firstError(errors, 'subject'))}
                        className={FIELD_INPUT_CLASS}
                        disabled={isSending}
                    />
                    {firstError(errors, 'subject') && <p className="mt-1.5 text-xs text-red-500">{firstError(errors, 'subject')}</p>}
                </div>

                <div>
                    <textarea
                        ref={messageRef}
                        value={draft.message}
                        onChange={(event) => onChange({ message: event.target.value, errors: withoutKey('message') })}
                        placeholder="Write your reply"
                        rows={8}
                        maxLength={10000}
                        aria-label="Message"
                        aria-invalid={Boolean(firstError(errors, 'message'))}
                        className="flex min-h-40 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-relaxed text-slate-800 shadow-xs placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/20 aria-invalid:border-red-300 disabled:opacity-50"
                        disabled={isSending}
                    />
                    {firstError(errors, 'message') && <p className="mt-1.5 text-xs text-red-500">{firstError(errors, 'message')}</p>}
                </div>

                <AttachmentsField
                    files={NO_ORDER_FILES}
                    attachmentIds={NO_PICKED_FILES}
                    uploads={draft.uploads}
                    error={firstError(errors, 'files')}
                    disabled={isSending}
                    onToggleFile={() => {}}
                    onAddUploads={addUploads}
                    onRemoveUpload={(key) => onChange({ uploads: draft.uploads.filter((upload) => upload.key !== key), errors: withoutKey('files') })}
                />
            </div>

            <div className="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">
                    {fromEmail ? `Sent from ${fromEmail}` : 'Sent from your account'}, with a copy kept in the company mailbox. Their message is
                    quoted under yours.
                </p>
                <PrimaryButton type="submit" className="h-10 shrink-0 px-5" disabled={isSending || isOverLimit}>
                    <Send />
                    {isSending ? 'Sending...' : 'Send'}
                </PrimaryButton>
            </div>
        </form>
    );
}
