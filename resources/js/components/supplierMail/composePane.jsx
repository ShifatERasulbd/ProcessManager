import { Send, Trash2 } from 'lucide-react';
import { Fragment } from 'react';
import { Link } from 'react-router-dom';

import { FIELD_INPUT_CLASS, FormCheckbox, InlineAlert, PrimaryButton } from '@/components/layout/page';
import AttachmentsField, { MAX_ATTACHMENT_BYTES, attachmentBytes } from '@/components/supplierMail/attachmentsField';
import { PaneHeader, plural } from '@/components/supplierMail/mailParts';
import RecipientInput from '@/components/supplierMail/recipientInput';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { fillLine, fillMessage } from '@/lib/email-template';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

/*
 * The subject and message a new email starts with, for the styles it covers:
 * [{ style, item_name, order_qty, composition, attachments }], the order
 * being emailed first. Their wording is the Super Admin's ("New email to
 * suppliers" on the Email Templates page): `template` is { subject, body }
 * with {placeholders}, from the server; STARTING_TEXT until it has come.
 */

const MAX_SUBJECT_LENGTH = 255;

/** The standard text, as in App\Services\EmailTemplates\EmailTemplates (SUPPLIER_INQUIRY). */
export const STARTING_TEXT = {
    subject: 'Fabric inquiry: {styles}',
    body: 'Dear Sir/Madam,\n\nPlease send us your best price and lead time for the following {order_or_styles}:\n\n{style_details}\n\n{attachments_note}\n\nBest regards,\n{sender_name}',
};

/** "Style 160 - Jkt"; "Style 160, 161 - Jkt" when the styles share the item. */
function namedStyles(styles) {
    const items = [...new Set(styles.map((style) => style.item_name))];

    return items.length === 1
        ? `Style ${styles.map((style) => style.style).join(', ')} - ${items[0]}`
        : styles.map((style) => `Style ${style.style} - ${style.item_name}`).join(', ');
}

/** The values of the placeholders, for these styles and the sender. */
function startingValues(styles, senderName) {
    const details = styles.map((style) =>
        [
            `Style: ${style.style}`,
            `Item: ${style.item_name}`,
            `Quantity: ${Number(style.order_qty || 0).toLocaleString()} pcs`,
            ...(style.color ? [`Color: ${style.color}`] : []),
            ...(style.size ? [`Size: ${style.size}`] : []),
            ...(style.composition ? [`Composition: ${style.composition}`] : []),
        ].join('\n'),
    );
    const hasFiles = styles.some((style) => (style.attachments ?? []).length > 0);

    return {
        styles: namedStyles(styles),
        style_details: details.join('\n\n'),
        order_or_styles: styles.length > 1 ? 'styles' : 'order',
        attachments_note: hasFiles
            ? styles.length > 1
                ? 'The files of these styles are attached for your reference.'
                : 'The order files are attached for your reference.'
            : '',
        sender_name: senderName || '',
    };
}

/** "Fabric inquiry: Style 160 - Jkt", or the Super Admin's subject, cut to fit. */
export function defaultSubject(styles, template = STARTING_TEXT, senderName = '') {
    const subject = fillLine(template?.subject || STARTING_TEXT.subject, startingValues(styles, senderName));

    return subject.length <= MAX_SUBJECT_LENGTH ? subject : `${subject.slice(0, MAX_SUBJECT_LENGTH - 1)}…`;
}

/** Each style's details, with its composition when it has one, in the Super Admin's message. */
export function defaultMessage(styles, senderName, template = STARTING_TEXT) {
    return fillMessage(template?.body || STARTING_TEXT.body, startingValues(styles, senderName));
}

/** Every file is picked to start with, unless together they are too big for one email. */
export function defaultAttachmentIds(files) {
    const total = files.reduce((sum, file) => sum + Number(file.size || 0), 0);
    return new Set(total <= MAX_ATTACHMENT_BYTES ? files.map((file) => file.id) : []);
}

/**
 * Says which picked styles have no composition, so the message has none for
 * them, with a link to add it on each order's edit page.
 */
function MissingComposition({ styles }) {
    if (styles.length === 0) {
        return null;
    }

    return (
        <p className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 ring-1 ring-inset ring-amber-600/15">
            {styles.length === 1 ? `Style ${styles[0].style} has` : `Styles ${styles.map((style) => style.style).join(', ')} have`} no
            composition yet, so the message has none for {styles.length === 1 ? 'it' : 'them'}. Add it on the order:{' '}
            {styles.map((style, index) => (
                <Fragment key={style.id}>
                    {index > 0 && ', '}
                    <Link to={`/order/${style.id}/edit`} className="font-medium text-blue-700 hover:underline">
                        Edit Style {style.style}
                    </Link>
                </Fragment>
            ))}
            .
        </p>
    );
}

/**
 * The styles of the order that the email covers, when it has several. The
 * order being emailed is always in; styles not approved yet cannot be picked.
 */
function StylePicker({ styles, selectedIds, currentId, onToggle, staleText, onRefreshText, error, disabled }) {
    return (
        <div className="rounded-xl border border-slate-200 p-3">
            <div className="mb-2 flex items-center justify-between gap-3">
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Styles in this email</p>
                <span className="text-xs text-slate-500">
                    {selectedIds.size} of {styles.length} picked
                </span>
            </div>

            <div className="flex flex-wrap gap-2">
                {styles.map((style) => {
                    const isCurrent = style.id === currentId;
                    const isApproved = style.approval === 'approved';
                    const checked = selectedIds.has(style.id);

                    return (
                        <label
                            key={style.id}
                            className={cn(
                                'flex max-w-full items-start gap-2 rounded-lg border px-2.5 py-1.5 text-xs transition-colors',
                                checked ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-slate-200 text-slate-600',
                                isApproved && !isCurrent ? 'cursor-pointer' : 'cursor-default',
                                !isApproved && 'opacity-60',
                            )}
                            title={isCurrent ? 'The order you are emailing is always in the email.' : undefined}
                        >
                            <FormCheckbox
                                checked={checked}
                                disabled={disabled || isCurrent || !isApproved}
                                onCheckedChange={() => onToggle(style.id)}
                                aria-label={`Style ${style.style}`}
                            />
                            <span className="min-w-0">
                                <span className="font-semibold">Style {style.style}</span> · {style.item_name} ·{' '}
                                {Number(style.order_qty || 0).toLocaleString()} pcs
                                {isCurrent && <span className="text-slate-500"> (this order)</span>}
                                <span className="block max-w-72 truncate text-[11px] text-slate-500" title={style.composition || undefined}>
                                    {!isApproved ? 'Not approved yet' : style.composition || 'No composition'}
                                </span>
                            </span>
                        </label>
                    );
                })}
            </div>

            {error && <p className="mt-2 text-xs text-red-500">{error}</p>}

            {staleText && (
                <p className="mt-2 text-xs text-amber-700">
                    You changed the subject or message, so they were not updated for the picked styles.{' '}
                    <button type="button" onClick={onRefreshText} disabled={disabled} className="font-medium text-blue-600 hover:underline">
                        Update them
                    </button>
                </p>
            )}
        </div>
    );
}

/** A "Cc" or "Bcc" button at the end of the To field, to show that field. */
function FieldToggle({ label, onClick }) {
    return (
        <button
            type="button"
            onClick={(event) => {
                event.stopPropagation();
                onClick();
            }}
            className="shrink-0 pt-1 text-sm font-medium text-slate-500 hover:text-blue-600"
        >
            {label}
        </button>
    );
}

/**
 * The right pane while writing an email. The page owns the draft; this renders
 * it and reports changes. `toChips`, `ccChips` and `bccChips` are RecipientInput
 * chips; the always-copied address is a fixed chip in `bccChips`. `from` is
 * { name, email, via }: who the email goes out from, and how. When the order
 * has several `styles`, a picker chooses which the email covers
 * (`selectedStyleIds`, onToggleStyle); `staleText` says the subject or message
 * were edited, so they were not rewritten for them (onRefreshText does).
 * Picked styles without a composition are pointed out, with links to add it.
 */
export default function ComposePane({
    from,
    toChips,
    ccChips,
    bccChips,
    showCc,
    showBcc,
    alwaysBcc,
    separately,
    files,
    uploads,
    draft,
    errors,
    requestError,
    partial,
    isSending,
    canSend,
    onAddTo,
    onAddCc,
    onAddBcc,
    onShowCc,
    onShowBcc,
    onSeparately,
    onDiscard,
    onChange,
    onToggleFile,
    onAddUploads,
    onRemoveUpload,
    onSubmit,
    styles = [],
    selectedStyleIds = new Set(),
    currentOrderId,
    onToggleStyle,
    staleText = false,
    onRefreshText,
}) {
    const isOverLimit = attachmentBytes(files, draft.attachmentIds, uploads) > MAX_ATTACHMENT_BYTES;
    const withoutComposition = styles.filter((style) => selectedStyleIds.has(style.id) && !style.composition);
    const toCount = toChips.length;
    const sendsSeparately = separately && toCount > 1;

    return (
        <form onSubmit={onSubmit} noValidate className="flex min-h-0 flex-1 flex-col">
            <PaneHeader>
                <span className="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <Send className="h-4 w-4 text-blue-600" /> New email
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
            </PaneHeader>

            <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-4">
                {requestError && <InlineAlert tone="red">{requestError}</InlineAlert>}

                {partial && (
                    <InlineAlert tone="amber" title={`${plural(partial.sentCount, 'email')} sent`}>
                        Could not send to {partial.failed.join(', ')}. They are still in To: press Send to try again.
                    </InlineAlert>
                )}

                {from?.email && (
                    <div className="flex min-h-10 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-sm">
                        <span className="w-10 shrink-0 text-slate-500">From</span>
                        <span className="min-w-0 truncate text-slate-800">
                            {from.name && <span className="font-medium">{from.name} </span>}
                            <span className="text-slate-500">&lt;{from.email}&gt;</span>
                        </span>
                    </div>
                )}

                <RecipientInput
                    id="compose-to"
                    label="To"
                    chips={toChips}
                    onAdd={onAddTo}
                    placeholder="Type email addresses, or click suppliers in the list"
                    error={firstError(errors, 'to')}
                    disabled={isSending}
                    trailing={
                        (!showCc || !showBcc) && (
                            <span className="flex shrink-0 gap-2">
                                {!showCc && <FieldToggle label="Cc" onClick={onShowCc} />}
                                {!showBcc && <FieldToggle label="Bcc" onClick={onShowBcc} />}
                            </span>
                        )
                    }
                />

                {showCc && (
                    <RecipientInput
                        id="compose-cc"
                        label="Cc"
                        chips={ccChips}
                        onAdd={onAddCc}
                        placeholder="Type email addresses to copy"
                        error={firstError(errors, 'cc')}
                        disabled={isSending}
                    />
                )}

                {showBcc && (
                    <RecipientInput
                        id="compose-bcc"
                        label="Bcc"
                        chips={bccChips}
                        onAdd={onAddBcc}
                        placeholder="Type email addresses to copy without the others seeing"
                        error={firstError(errors, 'bcc')}
                        disabled={isSending}
                    />
                )}

                {toCount > 1 && (
                    <label className="flex cursor-pointer items-start gap-2 px-1 text-xs text-slate-600">
                        <FormCheckbox checked={separately} disabled={isSending} onCheckedChange={(checked) => onSeparately(checked === true)} />
                        <span>
                            Send a separate email to each To address, so they do not see each other
                            {(ccChips.length > 0 || bccChips.length > 0) && ' (everyone in Cc and Bcc gets each one)'}.
                        </span>
                    </label>
                )}

                {styles.length > 1 && (
                    <StylePicker
                        styles={styles}
                        selectedIds={selectedStyleIds}
                        currentId={currentOrderId}
                        onToggle={onToggleStyle}
                        staleText={staleText}
                        onRefreshText={onRefreshText}
                        error={firstError(errors, 'order_ids')}
                        disabled={isSending}
                    />
                )}

                <MissingComposition styles={withoutComposition} />

                <div>
                    <Input
                        value={draft.subject}
                        onChange={(event) => onChange('subject', event.target.value)}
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
                        value={draft.message}
                        onChange={(event) => onChange('message', event.target.value)}
                        placeholder="Write your message"
                        rows={12}
                        maxLength={10000}
                        aria-label="Message"
                        aria-invalid={Boolean(firstError(errors, 'message'))}
                        className="flex min-h-56 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-relaxed text-slate-800 shadow-xs placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/20 aria-invalid:border-red-300 disabled:opacity-50"
                        disabled={isSending}
                    />
                    {firstError(errors, 'message') && <p className="mt-1.5 text-xs text-red-500">{firstError(errors, 'message')}</p>}
                </div>

                <AttachmentsField
                    files={files}
                    attachmentIds={draft.attachmentIds}
                    uploads={uploads}
                    error={firstError(errors, 'attachment_ids') || firstError(errors, 'files')}
                    disabled={isSending}
                    onToggleFile={onToggleFile}
                    onAddUploads={onAddUploads}
                    onRemoveUpload={onRemoveUpload}
                />
            </div>

            <div className="flex shrink-0 flex-col gap-3 border-t border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">
                    {from?.email ? `Sent from ${from.email}` : 'Sent from your account'}
                    {alwaysBcc.length > 0 && `, with a blind copy to ${alwaysBcc.join(', ')}`}.
                </p>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={!canSend || isSending || isOverLimit}>
                    <Send />
                    {isSending ? 'Sending...' : sendsSeparately ? `Send ${toCount} emails` : 'Send'}
                </PrimaryButton>
            </div>
        </form>
    );
}
