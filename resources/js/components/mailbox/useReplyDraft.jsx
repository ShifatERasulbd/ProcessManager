import { Reply, ReplyAll } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { replyToInboxEmail } from '@/pages/Mailbox/api';

/*
 * Answering an email that reached the company mailbox, shared by the Email
 * page and an order's Email Suppliers page. The page shows ReplyButtons and,
 * while a draft is open, ReplyComposer with what useReplyDraft returns.
 */

const lower = (value) => (value || '').trim().toLowerCase();

// A quick check before sending; the server does the full validation.
export const isAddress = (value) => /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/.test(value || '');

// "Re: " unless the subject already says it is a reply.
export const replySubject = (subject) =>
    /^\s*(re|aw|sv|antw)\s*(\[\d+\])?\s*[:：]/i.test(subject || '') ? subject : `Re: ${subject || ''}`.trim();

/**
 * Who a reply goes to: the sender; for "reply all", everyone else the email
 * went to as well, in Cc, but not the user themself.
 */
export function replyAddresses(email, mode, ownAddress) {
    const sender = lower(email.from_address);
    const others = [...(email.to ?? []), ...(email.cc ?? [])]
        .map((address) => lower(address.email))
        .filter((address) => isAddress(address) && address !== sender && address !== lower(ownAddress));

    return { to: [sender], cc: mode === 'all' ? [...new Set(others)] : [] };
}

/** Whether an email can be answered: it needs a usable sender address. */
export const canAnswerEmail = (email) => isAddress(lower(email?.from_address));

/** Reply, and Reply all when the email went to others too. onReply(mode) gets 'one' or 'all'. */
export function ReplyButtons({ email, ownAddress, onReply }) {
    const hasOthers = replyAddresses(email, 'all', ownAddress).cc.length > 0;

    return (
        <>
            <Button type="button" variant="outline" size="sm" className="h-9 rounded-lg" onClick={() => onReply('one')}>
                <Reply className="h-4 w-4" /> Reply
            </Button>
            {hasOthers && (
                <Button type="button" variant="outline" size="sm" className="h-9 rounded-lg" onClick={() => onReply('all')}>
                    <ReplyAll className="h-4 w-4" /> Reply all
                </Button>
            )}
        </>
    );
}

/**
 * The reply being written ({ replyId, mode, to, cc, showCc, subject, message,
 * uploads, errors, requestError, isSending }, or null) and what changes it.
 * onSent(email, replyId) gets the sent email; onSaved(email) gets one the
 * mail server refused, which is still saved (status "failed").
 */
export function useReplyDraft({ ownAddress, onSent, onSaved }) {
    const [draft, setDraft] = useState(null);

    // Starts a reply ('one') or reply all ('all') to an email, under it.
    const startReply = (email, mode) => {
        if (draft && draft.replyId === email.id) {
            // Switching between Reply and Reply all keeps what was written.
            setDraft({ ...draft, mode, ...replyAddresses(email, mode, ownAddress), showCc: draft.showCc || mode === 'all', errors: {} });
            return;
        }

        if (draft?.message.trim() && !window.confirm('Discard the reply you were writing?')) {
            return;
        }

        const addresses = replyAddresses(email, mode, ownAddress);
        setDraft({
            replyId: email.id,
            mode,
            ...addresses,
            showCc: addresses.cc.length > 0,
            subject: replySubject(email.subject),
            message: '',
            uploads: [],
            errors: {},
            requestError: '',
            isSending: false,
        });
    };

    const changeDraft = (changes) => setDraft((previous) => (previous ? { ...previous, ...changes } : previous));

    const discardDraft = () => {
        if (draft?.message.trim() && !window.confirm('Discard this reply?')) {
            return;
        }
        setDraft(null);
    };

    const sendReply = async (event) => {
        event.preventDefault();
        if (!draft || draft.isSending) {
            return;
        }

        const subject = draft.subject.trim();
        const message = draft.message.trim();
        const errors = {};
        if (draft.to.length === 0) {
            errors.to = ['Add at least one address to send to.'];
        }
        if (!subject) {
            errors.subject = ['The subject is required.'];
        }
        if (!message) {
            errors.message = ['Write a message.'];
        }
        if (Object.keys(errors).length > 0) {
            changeDraft({ errors });
            return;
        }

        const { replyId, to } = draft;
        changeDraft({ isSending: true, errors: {}, requestError: '' });

        try {
            const result = await replyToInboxEmail(replyId, {
                to,
                cc: draft.cc,
                subject,
                message,
                files: draft.uploads.map((upload) => upload.file),
            });

            onSent?.(result.email, replyId);
            setDraft(null);
            toast.success(`Reply sent to ${to.join(', ')}.`, { style: { color: '#16a34a' } });
        } catch (error) {
            if (error.payload?.email) {
                onSaved?.(error.payload.email);
            }

            const fieldErrors = error.payload?.errors || {};
            if (Object.keys(fieldErrors).length > 0) {
                changeDraft({ errors: fieldErrors, isSending: false });
            } else {
                const text = error.message || 'Failed to send the reply.';
                changeDraft({ requestError: text, isSending: false });
                toast.error(text, { style: { color: '#dc2626' } });
            }
        }
    };

    return { draft, startReply, changeDraft, discardDraft, sendReply };
}
