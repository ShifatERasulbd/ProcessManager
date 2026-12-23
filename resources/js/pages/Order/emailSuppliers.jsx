import { ArrowLeft, Inbox, Mail, MousePointerClick, SquarePen } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { toast } from 'sonner';

import { InlineAlert, LoadingState, PrimaryButton } from '@/components/layout/page';
import ReplyComposer from '@/components/mailbox/replyComposer';
import { ReplyButtons, canAnswerEmail, useReplyDraft } from '@/components/mailbox/useReplyDraft';
import { formatFileSize } from '@/components/order/orderOptions';
import { MAX_ATTACHMENT_BYTES, attachmentBytes } from '@/components/supplierMail/attachmentsField';
import ComposePane, { STARTING_TEXT, defaultAttachmentIds, defaultMessage, defaultSubject } from '@/components/supplierMail/composePane';
import InboxList from '@/components/supplierMail/inboxList';
import { EmptyPane, FolderTab, PaneHeader, plural } from '@/components/supplierMail/mailParts';
import ReplyPane from '@/components/supplierMail/replyPane';
import SentEmailPane from '@/components/supplierMail/sentEmailPane';
import SentList from '@/components/supplierMail/sentList';
import SupplierList from '@/components/supplierMail/supplierList';
import { useAppContext } from '@/context/AppContext';
import { withoutError } from '@/lib/form-errors';
import { fetchSuppliers } from '@/pages/Supplier/api';

import {
    checkSupplierReplies,
    fetchOrder,
    fetchSupplierEmails,
    fetchSupplierReplies,
    markSupplierReplyRead,
    sendOrderToSuppliers,
} from './api';

const lower = (value) => (value || '').toLowerCase();

/** The order files of these styles; with several styles each file is labelled with its style. */
const filesOf = (styles, labelled) =>
    styles.flatMap((style) =>
        (style.attachments ?? []).map((file) => (labelled ? { ...file, style_label: `Style ${style.style}` } : file)),
    );

// While the page is open, new replies are looked for this often.
const INBOX_CHECK_MS = 2 * 60 * 1000;

/**
 * Email an approved order, laid out like a mail app: suppliers or sent emails
 * on the left, and the email being written or read on the right. To holds the
 * suppliers clicked in the list plus any addresses typed in; Cc and Bcc hold
 * typed addresses. Emails go out from the signed-in user, and the server always
 * blind-copies the company mailbox (`alwaysBcc`), shown as a fixed Bcc chip.
 * The Inbox shows what reached the company mailbox: replies to this order's
 * emails, and under "Other", mail answering no order email.
 *
 * When the order was created with several styles, an email can cover more of
 * them: picking a style adds its details (with its composition) to the
 * subject and message, unless those were edited by hand, and its files.
 */
export default function EmailSuppliers() {
    const { id } = useParams();
    const { setPageTitle, user, can } = useAppContext();

    const [order, setOrder] = useState(null);
    const [orderError, setOrderError] = useState('');
    const [isLoading, setIsLoading] = useState(true);
    const [suppliers, setSuppliers] = useState([]);
    const [suppliersError, setSuppliersError] = useState('');
    const [emails, setEmails] = useState([]);
    const [emailsError, setEmailsError] = useState('');
    // Who new emails are from ({ name, email }), and who always gets a blind copy.
    const [from, setFrom] = useState(null);
    const [alwaysBcc, setAlwaysBcc] = useState([]);

    // The Inbox: replies to this order's emails, and mail answering no order email.
    const [replies, setReplies] = useState([]);
    const [otherMail, setOtherMail] = useState([]);
    const [repliesError, setRepliesError] = useState('');
    const [checkError, setCheckError] = useState('');
    const [isChecking, setIsChecking] = useState(false);
    const [lastChecked, setLastChecked] = useState(null);
    const [selectedReplyId, setSelectedReplyId] = useState(null);
    const checkingRef = useRef(false);
    const knownRepliesRef = useRef([]);

    const [folder, setFolder] = useState('suppliers');
    const [selectedEmailId, setSelectedEmailId] = useState(null);

    // The email being written.
    const [isComposing, setIsComposing] = useState(false);
    const [pickedIds, setPickedIds] = useState(new Set());
    const [extraTo, setExtraTo] = useState([]);
    const [cc, setCc] = useState([]);
    const [showCc, setShowCc] = useState(false);
    // Typed Bcc addresses; the always-copied ones are added by the server.
    const [bcc, setBcc] = useState([]);
    const [showBcc, setShowBcc] = useState(false);
    const [separately, setSeparately] = useState(false);
    const [draft, setDraft] = useState({ subject: '', message: '', attachmentIds: new Set() });
    // The styles of the order (this one first) and those the email covers.
    const [styles, setStyles] = useState([]);
    const [styleIds, setStyleIds] = useState(new Set());
    // The subject and message as last written for the picked styles: while the
    // draft still matches them, picking styles rewrites them.
    const autoTextRef = useRef({ subject: '', message: '' });
    // The Super Admin's starting subject and message, with {placeholders}.
    const startingTextRef = useRef(STARTING_TEXT);
    const [staleText, setStaleText] = useState(false);
    // Files added from the computer for this email only: [{ key, file }].
    const [uploads, setUploads] = useState([]);
    const [errors, setErrors] = useState({});
    const [requestError, setRequestError] = useState('');
    const [partial, setPartial] = useState(null);
    const [isSending, setIsSending] = useState(false);

    // The top bar names the order, as the page has no order panel.
    useEffect(() => {
        setPageTitle(order ? `Email Suppliers · Style ${order.style} · ${order.item_name}` : 'Email Suppliers');
    }, [setPageTitle, order]);

    useEffect(() => {
        let ignore = false;

        async function load() {
            setIsLoading(true);
            setOrderError('');

            const [orderResult, suppliersResult, emailsResult, repliesResult] = await Promise.allSettled([
                fetchOrder(id),
                fetchSuppliers(),
                fetchSupplierEmails(id),
                fetchSupplierReplies(id),
            ]);

            if (ignore) {
                return;
            }

            if (emailsResult.status === 'fulfilled' && emailsResult.value?.starting_text) {
                startingTextRef.current = emailsResult.value.starting_text;
            }

            if (orderResult.status === 'fulfilled') {
                const loaded = orderResult.value;
                const loadedStyles = emailsResult.status === 'fulfilled' ? emailsResult.value?.styles : null;
                // Without the list, the email can still cover this order.
                const orderStyles = Array.isArray(loadedStyles) && loadedStyles.length > 0 ? loadedStyles : [loaded];
                const current = orderStyles.filter((style) => style.id === loaded.id);
                setOrder(loaded);
                setStyles(orderStyles);
                setStyleIds(new Set([loaded.id]));
                setDraft({
                    ...textFor(current.length > 0 ? current : [loaded]),
                    attachmentIds: defaultAttachmentIds(filesOf(current, orderStyles.length > 1)),
                });
            } else {
                setOrderError(
                    orderResult.reason?.status === 404
                        ? 'This order does not exist or was deleted.'
                        : orderResult.reason?.message || 'Failed to load the order.',
                );
            }

            if (suppliersResult.status === 'fulfilled') {
                setSuppliers(suppliersResult.value);
            } else {
                setSuppliersError(suppliersResult.reason?.message || 'Failed to load suppliers.');
            }

            if (emailsResult.status === 'fulfilled') {
                const loaded = emailsResult.value ?? {};
                setEmails(Array.isArray(loaded.emails) ? loaded.emails : []);
                setFrom(loaded.from ?? null);
                setAlwaysBcc(Array.isArray(loaded.always_bcc) ? loaded.always_bcc : []);
            } else {
                setEmailsError(emailsResult.reason?.message || 'Failed to load sent emails.');
            }

            if (repliesResult.status === 'fulfilled') {
                setReplies(Array.isArray(repliesResult.value?.replies) ? repliesResult.value.replies : []);
                setOtherMail(Array.isArray(repliesResult.value?.other) ? repliesResult.value.other : []);
            } else {
                setRepliesError(repliesResult.reason?.message || 'Failed to load replies.');
            }

            setIsLoading(false);
        }

        load();

        return () => {
            ignore = true;
        };
        // The signature uses the name of whoever is signed in when the page opens.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id]);

    useEffect(() => {
        knownRepliesRef.current = [...replies, ...otherMail];
    }, [replies, otherMail]);

    // The subject and message for these styles, remembered as the automatic ones.
    function textFor(list) {
        const text = {
            subject: defaultSubject(list, startingTextRef.current, user?.name),
            message: defaultMessage(list, user?.name, startingTextRef.current),
        };
        autoTextRef.current = text;
        return text;
    }

    // Asks the server to read new replies from the mailbox; it lists this order's.
    const checkInbox = useCallback(async () => {
        if (checkingRef.current) {
            return;
        }

        checkingRef.current = true;
        setIsChecking(true);

        try {
            const result = await checkSupplierReplies(id);
            const next = Array.isArray(result?.replies) ? result.replies : [];
            const nextOther = Array.isArray(result?.other) ? result.other : [];
            const known = new Set(knownRepliesRef.current.map((reply) => reply.id));
            const arrived = [...next, ...nextOther].filter((reply) => !known.has(reply.id));

            setReplies(next);
            setOtherMail(nextOther);
            setRepliesError('');
            setCheckError(result?.error || '');

            if (arrived.length === 1) {
                toast.info(`New email from ${arrived[0].from_name || arrived[0].from_address}.`);
            } else if (arrived.length > 1) {
                toast.info(`${plural(arrived.length, 'new email')} in the Inbox.`);
            }
        } catch (error) {
            setCheckError(error.message || 'Could not check the mailbox for new replies.');
        } finally {
            checkingRef.current = false;
            setIsChecking(false);
            setLastChecked(new Date());
        }
    }, [id]);

    // Once the page has loaded, look for new replies, then again every two minutes.
    const hasOrder = Boolean(order);
    useEffect(() => {
        if (isLoading || !hasOrder) {
            return undefined;
        }

        checkInbox();
        const timer = setInterval(checkInbox, INBOX_CHECK_MS);
        return () => clearInterval(timer);
    }, [isLoading, hasOrder, checkInbox]);

    // When this order was last accepted for each supplier (emails are newest first).
    const lastEmailed = useMemo(() => {
        const map = new Map();
        emails
            .filter((email) => email.status === 'sent')
            .forEach((email) =>
                (email.recipients ?? []).forEach((recipient) => {
                    if (recipient.supplier_id && !map.has(recipient.supplier_id)) {
                        map.set(recipient.supplier_id, email.created_at);
                    }
                }),
            );
        return map;
    }, [emails]);

    const supplierByEmail = useMemo(() => {
        const map = new Map();
        suppliers.forEach((supplier) => {
            if (supplier.email && !map.has(lower(supplier.email))) {
                map.set(lower(supplier.email), supplier);
            }
        });
        return map;
    }, [suppliers]);

    const isApproved = order?.approval === 'approved';
    const canSend = isApproved && can('update-orders');
    const selectedStyles = styles.filter((style) => styleIds.has(style.id));
    const files = filesOf(selectedStyles, styles.length > 1);
    const selectedEmail = emails.find((email) => email.id === selectedEmailId) ?? null;
    const selectedReply = [...replies, ...otherMail].find((reply) => reply.id === selectedReplyId) ?? null;
    const unreadCount = [...replies, ...otherMail].filter((reply) => !reply.read_at).length;

    const replyCounts = useMemo(() => {
        const counts = new Map();
        replies.forEach((reply) => counts.set(reply.order_supplier_email_id, (counts.get(reply.order_supplier_email_id) ?? 0) + 1));
        return counts;
    }, [replies]);

    // To: the picked suppliers, then the typed addresses, without repeats.
    const pickedSuppliers = suppliers.filter((supplier) => pickedIds.has(supplier.id) && supplier.email);
    const toAddresses = [...new Set([...pickedSuppliers.map((supplier) => lower(supplier.email)), ...extraTo])];

    const resetFeedback = () => {
        setErrors({});
        setRequestError('');
        setPartial(null);
    };

    const clearError = (key) => setErrors((previous) => withoutError(previous, key));

    const resetCompose = () => {
        setIsComposing(false);
        setPickedIds(new Set());
        setExtraTo([]);
        setCc([]);
        setShowCc(false);
        setBcc([]);
        setShowBcc(false);
        setSeparately(false);
        setUploads([]);
        if (order) {
            const current = styles.filter((style) => style.id === order.id);
            setStyleIds(new Set([order.id]));
            setDraft({
                ...textFor(current.length > 0 ? current : [order]),
                attachmentIds: defaultAttachmentIds(filesOf(current, styles.length > 1)),
            });
        }
        setStaleText(false);
        resetFeedback();
    };

    /**
     * Adds a style to the email or takes it out. Its files are ticked (if
     * they still fit in one email) or unticked, and the subject and message
     * are rewritten for the picked styles, unless they were edited by hand.
     */
    const toggleStyle = (styleId) => {
        if (styleId === order?.id) {
            return;
        }

        const next = new Set(styleIds);
        const adding = !next.has(styleId);
        if (adding) {
            next.add(styleId);
        } else {
            next.delete(styleId);
        }

        const style = styles.find((item) => item.id === styleId);
        const styleFileIds = (style?.attachments ?? []).map((file) => file.id);
        const attachmentIds = new Set(draft.attachmentIds);
        if (adding) {
            const withThem = new Set([...attachmentIds, ...styleFileIds]);
            if (attachmentBytes(filesOf(styles, false), withThem, uploads) <= MAX_ATTACHMENT_BYTES) {
                styleFileIds.forEach((fileId) => attachmentIds.add(fileId));
            }
        } else {
            styleFileIds.forEach((fileId) => attachmentIds.delete(fileId));
        }

        const previousAuto = autoTextRef.current;
        const list = styles.filter((item) => next.has(item.id));
        const text = {
            subject: defaultSubject(list, startingTextRef.current, user?.name),
            message: defaultMessage(list, user?.name, startingTextRef.current),
        };
        const subjectIsAuto = draft.subject === previousAuto.subject;
        const messageIsAuto = draft.message === previousAuto.message;

        autoTextRef.current = {
            subject: subjectIsAuto ? text.subject : previousAuto.subject,
            message: messageIsAuto ? text.message : previousAuto.message,
        };
        setStyleIds(next);
        setDraft({
            subject: subjectIsAuto ? text.subject : draft.subject,
            message: messageIsAuto ? text.message : draft.message,
            attachmentIds,
        });
        setStaleText(!subjectIsAuto || !messageIsAuto);
        clearError('order_ids');
        clearError('attachment_ids');
    };

    // Rewrites the subject and message for the picked styles, dropping hand edits.
    const refreshText = () => {
        setDraft((previous) => ({ ...previous, ...textFor(selectedStyles) }));
        setStaleText(false);
        clearError('subject');
        clearError('message');
    };

    const openCompose = () => {
        setFolder('suppliers');
        setIsComposing(true);
    };

    // Opens a reply in the Inbox, marking it read.
    const openReply = (reply) => {
        setFolder('inbox');
        setSelectedReplyId(reply.id);

        if (!reply.read_at) {
            const readAt = new Date().toISOString();
            const markRead = (previous) => previous.map((item) => (item.id === reply.id ? { ...item, read_at: readAt } : item));
            setReplies(markRead);
            setOtherMail(markRead);
            // If this fails, the reply just shows as unread again after the next check.
            markSupplierReplyRead(id, reply.id).catch(() => {});
        }
    };

    const openSentEmail = (emailId) => {
        setFolder('sent');
        setSelectedEmailId(emailId);
    };

    // Answering an Inbox email, under it. The answer goes to Sent when it is about this order.
    const addAnswerToSent = (email) => {
        if (email?.order?.id === order?.id) {
            setEmails((previous) => [email, ...previous.filter((item) => item.id !== email.id)]);
        }
    };
    const answer = useReplyDraft({ ownAddress: user?.email, onSent: addAnswerToSent, onSaved: addAnswerToSent });

    // Splits addresses into suppliers to pick (by their address) and typed addresses.
    const splitAddresses = (addresses) => {
        const ids = new Set();
        const typed = [];
        addresses.forEach((address) => {
            const supplier = supplierByEmail.get(lower(address));
            if (supplier) {
                ids.add(supplier.id);
            } else {
                typed.push(lower(address));
            }
        });
        return { ids, typed };
    };

    const addTo = (addresses) => {
        const { ids, typed } = splitAddresses(addresses);
        setPickedIds((previous) => new Set([...previous, ...ids]));
        setExtraTo((previous) => [...new Set([...previous, ...typed])]);
        // Someone in To does not need a copy as well.
        setCc((previous) => previous.filter((address) => !addresses.includes(address)));
        setBcc((previous) => previous.filter((address) => !addresses.includes(address)));
        clearError('to');
    };

    const addCc = (addresses) => {
        setCc((previous) => [...new Set([...previous, ...addresses.filter((address) => !toAddresses.includes(address))])]);
        setBcc((previous) => previous.filter((address) => !addresses.includes(address)));
        clearError('cc');
    };

    const addBcc = (addresses) => {
        const taken = new Set([...toAddresses, ...cc, ...alwaysBcc]);
        setBcc((previous) => [...new Set([...previous, ...addresses.filter((address) => !taken.has(address))])]);
        clearError('bcc');
    };

    const toggleSupplier = (supplierId) => {
        setPickedIds((previous) => {
            const next = new Set(previous);
            if (next.has(supplierId)) {
                next.delete(supplierId);
            } else {
                next.add(supplierId);
            }
            return next;
        });
        setIsComposing(true);
        clearError('to');
    };

    const changeDraft = (field, value) => {
        setDraft((previous) => ({ ...previous, [field]: value }));
        clearError(field);
    };

    const toggleFile = (fileId) => {
        setDraft((previous) => {
            const attachmentIds = new Set(previous.attachmentIds);
            if (attachmentIds.has(fileId)) {
                attachmentIds.delete(fileId);
            } else {
                attachmentIds.add(fileId);
            }
            return { ...previous, attachmentIds };
        });
        clearError('attachment_ids');
    };

    const addUploads = (newFiles) => {
        setUploads((previous) => {
            const keys = new Set(previous.map((upload) => upload.key));
            const added = newFiles
                .map((file) => ({ key: `${file.name}-${file.size}-${file.lastModified}`, file }))
                .filter((upload) => !keys.has(upload.key));
            return [...previous, ...added];
        });
        clearError('files');
        clearError('attachment_ids');
    };

    const removeUpload = (key) => {
        setUploads((previous) => previous.filter((upload) => upload.key !== key));
        clearError('files');
        clearError('attachment_ids');
    };

    // Copies a sent email into a new one, to the same addresses, with the styles whose files it carried.
    const sendAgain = (email) => {
        const allFiles = filesOf(styles, false);
        const sentFiles = allFiles.filter((file) => email.attachments?.includes(file.original_name));
        const sentStyleIds = new Set(sentFiles.map((file) => file.order_id));
        const againIds = new Set(
            styles
                .filter((style) => style.id === order.id || (sentStyleIds.has(style.id) && style.approval === 'approved'))
                .map((style) => style.id),
        );
        const { ids, typed } = splitAddresses((email.recipients ?? []).map((recipient) => recipient.email));
        setPickedIds(ids);
        setExtraTo(typed);
        setCc(email.cc ?? []);
        setShowCc((email.cc ?? []).length > 0);
        // The always-copied addresses are added again by the server.
        const typedBcc = (email.bcc ?? []).filter((address) => !alwaysBcc.includes(address));
        setBcc(typedBcc);
        setShowBcc(typedBcc.length > 0);
        setSeparately(false);
        setUploads([]);
        setStyleIds(againIds);
        // The text is the email's own: picking styles will not rewrite it.
        autoTextRef.current = { subject: '', message: '' };
        setStaleText(false);
        setDraft({
            subject: email.subject,
            message: email.message,
            attachmentIds: new Set(sentFiles.filter((file) => againIds.has(file.order_id)).map((file) => file.id)),
        });
        resetFeedback();
        openCompose();

        // Uploaded files are sent, not kept, so only the order's own files come back.
        const orderFileNames = new Set(allFiles.map((file) => file.original_name));
        const notKept = (email.attachments ?? []).filter((name) => !orderFileNames.has(name));
        if (notKept.length > 0) {
            toast.info(`Attach ${notKept.join(', ')} again: files added from your computer are not kept.`);
        }
    };

    const handleSubmit = async (event) => {
        event.preventDefault();

        const subject = draft.subject.trim();
        const message = draft.message.trim();
        const pickedBytes = attachmentBytes(files, draft.attachmentIds, uploads);

        const clientErrors = {};
        if (toAddresses.length === 0) {
            clientErrors.to = ['Add at least one address to send to.'];
        }
        if (!subject) {
            clientErrors.subject = ['The subject is required.'];
        }
        if (!message) {
            clientErrors.message = ['The message is required.'];
        }
        if (pickedBytes > MAX_ATTACHMENT_BYTES) {
            clientErrors.attachment_ids = [
                `The attached files add up to ${formatFileSize(pickedBytes)}. One email can carry at most ${formatFileSize(MAX_ATTACHMENT_BYTES)} of files.`,
            ];
        }
        if (Object.keys(clientErrors).length > 0) {
            setErrors(clientErrors);
            return;
        }

        setIsSending(true);
        resetFeedback();

        try {
            const result = await sendOrderToSuppliers(order.id, {
                to: toAddresses,
                cc,
                bcc,
                separately: separately && toAddresses.length > 1,
                order_ids: selectedStyles.filter((style) => style.id !== order.id).map((style) => style.id),
                attachment_ids: [...draft.attachmentIds],
                files: uploads.map((upload) => upload.file),
                subject,
                message,
            });
            const saved = result?.emails ?? [];
            const failed = saved.filter((email) => email.status === 'failed');
            setEmails((previous) => [...saved, ...previous]);

            if (failed.length === 0) {
                toast.success(
                    saved.length > 1 ? `${plural(saved.length, 'email')} sent.` : `Email sent to ${plural(toAddresses.length, 'recipient')}.`,
                    { style: { color: '#16a34a' } },
                );
                resetCompose();
                setFolder('sent');
                setSelectedEmailId(saved[0]?.id ?? null);
                return;
            }

            // Only separate emails can partly fail: leave the failed addresses in To so Send tries them again.
            const failedAddresses = failed.flatMap((email) => email.recipients.map((recipient) => recipient.email));
            const { ids, typed } = splitAddresses(failedAddresses);
            setPickedIds(ids);
            setExtraTo(typed);
            setPartial({ sentCount: saved.length - failed.length, failed: failedAddresses });
            toast.warning(`${plural(saved.length - failed.length, 'email')} sent, ${failed.length} failed.`);
        } catch (error) {
            const fieldErrors = error.payload?.errors || {};

            if (Array.isArray(error.payload?.emails)) {
                setEmails((previous) => [...error.payload.emails, ...previous]);
            }

            if (Object.keys(fieldErrors).length > 0) {
                setErrors(fieldErrors);
            } else {
                const text = error.message || 'Failed to send the email.';
                setRequestError(text);
                toast.error(text, { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSending(false);
        }
    };

    if (isLoading) {
        return <LoadingState label="Loading order..." />;
    }

    if (!order) {
        return (
            <div className="space-y-4">
                <InlineAlert tone="red">{orderError}</InlineAlert>
                <Link to="/order?status=approved" className="inline-flex items-center gap-2 text-sm font-medium text-blue-600 hover:underline">
                    <ArrowLeft className="h-4 w-4" /> Back to Approved Orders
                </Link>
            </div>
        );
    }

    const composeButton = (
        <PrimaryButton type="button" size="sm" className="h-9 px-4" onClick={openCompose} disabled={!canSend}>
            <SquarePen className="h-4 w-4" /> Compose
        </PrimaryButton>
    );

    const toChips = [
        ...pickedSuppliers.map((supplier) => ({
            key: `supplier-${supplier.id}`,
            label: supplier.name,
            detail: lower(supplier.email),
            onRemove: () => toggleSupplier(supplier.id),
        })),
        ...extraTo
            .filter((address) => !pickedSuppliers.some((supplier) => lower(supplier.email) === address))
            .map((address) => ({
                key: `to-${address}`,
                label: address,
                onRemove: () => setExtraTo((previous) => previous.filter((item) => item !== address)),
            })),
    ];

    const ccChips = cc.map((address) => ({
        key: `cc-${address}`,
        label: address,
        onRemove: () => setCc((previous) => previous.filter((item) => item !== address)),
    }));

    // The company mailbox is always blind-copied, unless it is already in To or Cc.
    const bccChips = [
        ...alwaysBcc
            .filter((address) => !toAddresses.includes(address) && !cc.includes(address))
            .map((address) => ({
                key: `always-${address}`,
                label: address,
                lockedReason: 'Every supplier email is blind-copied here.',
            })),
        ...bcc.map((address) => ({
            key: `bcc-${address}`,
            label: address,
            onRemove: () => setBcc((previous) => previous.filter((item) => item !== address)),
        })),
    ];

    let rightPane;
    if (folder === 'inbox') {
        // Answering sends an email, so it needs the same permission as Compose,
        // but not an approved order. Mail with no usable sender cannot be answered.
        const canAnswer = selectedReply && can('update-orders') && canAnswerEmail(selectedReply);
        const isDrafting = selectedReply && answer.draft?.replyId === selectedReply.id;
        const replyButtons = canAnswer && (
            <ReplyButtons email={selectedReply} ownAddress={user?.email} onReply={(mode) => answer.startReply(selectedReply, mode)} />
        );

        rightPane = selectedReply ? (
            <ReplyPane
                key={selectedReply.id}
                orderId={order.id}
                reply={selectedReply}
                email={emails.find((email) => email.id === selectedReply.order_supplier_email_id) ?? null}
                onOpenEmail={openSentEmail}
                composeButton={
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {!isDrafting && replyButtons}
                        {composeButton}
                    </div>
                }
            >
                {isDrafting ? (
                    <ReplyComposer
                        draft={answer.draft}
                        senderName={selectedReply.from_name || selectedReply.from_address}
                        fromEmail={user?.email}
                        onChange={answer.changeDraft}
                        onDiscard={answer.discardDraft}
                        onSubmit={answer.sendReply}
                    />
                ) : (
                    canAnswer && <div className="flex flex-wrap gap-2 border-t border-slate-100 pt-4">{replyButtons}</div>
                )}
            </ReplyPane>
        ) : (
            <>
                <PaneHeader className="justify-end">{composeButton}</PaneHeader>
                <EmptyPane icon={Inbox} title="No reply selected" description="Pick a reply from the list to read it." />
            </>
        );
    } else if (folder === 'sent') {
        rightPane = selectedEmail ? (
            <SentEmailPane
                email={selectedEmail}
                replies={replies.filter((reply) => reply.order_supplier_email_id === selectedEmail.id)}
                onOpenReply={openReply}
                onSendAgain={sendAgain}
                canSend={canSend}
                composeButton={composeButton}
            />
        ) : (
            <>
                <PaneHeader className="justify-end">{composeButton}</PaneHeader>
                <EmptyPane icon={Mail} title="No email selected" description="Pick a sent email from the list to read it." />
            </>
        );
    } else if (isComposing) {
        rightPane = (
            <ComposePane
                from={from}
                toChips={toChips}
                ccChips={ccChips}
                bccChips={bccChips}
                showCc={showCc}
                showBcc={showBcc || bccChips.length > 0}
                alwaysBcc={alwaysBcc}
                separately={separately}
                files={files}
                draft={draft}
                errors={errors}
                requestError={requestError}
                partial={partial}
                isSending={isSending}
                canSend={canSend}
                onAddTo={addTo}
                onAddCc={addCc}
                onAddBcc={addBcc}
                onShowCc={() => setShowCc(true)}
                onShowBcc={() => setShowBcc(true)}
                onSeparately={setSeparately}
                onDiscard={resetCompose}
                onChange={changeDraft}
                onToggleFile={toggleFile}
                uploads={uploads}
                onAddUploads={addUploads}
                onRemoveUpload={removeUpload}
                onSubmit={handleSubmit}
                styles={styles}
                selectedStyleIds={styleIds}
                currentOrderId={order.id}
                onToggleStyle={toggleStyle}
                staleText={staleText}
                onRefreshText={refreshText}
            />
        );
    } else {
        rightPane = (
            <>
                <PaneHeader className="justify-end">{composeButton}</PaneHeader>
                <EmptyPane
                    icon={MousePointerClick}
                    title="No email open"
                    description={
                        canSend
                            ? 'Click Compose to write an email, or click suppliers in the list to start one to them.'
                            : 'Only approved orders can be emailed to suppliers.'
                    }
                />
            </>
        );
    }

    return (
        <div className="space-y-4">
            {!isApproved && (
                <InlineAlert tone="amber">This order is not approved yet, so it cannot be emailed to suppliers.</InlineAlert>
            )}

            <div className="grid overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:h-[calc(100svh-6.5rem)] lg:grid-cols-[380px_minmax(0,1fr)] lg:grid-rows-1">
                {/* Suppliers or sent emails */}
                <section className="flex min-h-[26rem] flex-col border-b border-slate-200 lg:min-h-0 lg:border-b-0 lg:border-r">
                    <PaneHeader className="justify-start gap-4 px-3">
                        <Link
                            to="/order?status=approved"
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                            aria-label="Back to Approved Orders"
                            title="Back to Approved Orders"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <FolderTab
                            label="Suppliers"
                            count={suppliers.length}
                            active={folder === 'suppliers'}
                            onClick={() => setFolder('suppliers')}
                        />
                        <FolderTab label="Sent" count={emails.length} active={folder === 'sent'} onClick={() => setFolder('sent')} />
                        {/* Unread emails in blue; the total once all are read. */}
                        <FolderTab
                            label="Inbox"
                            count={unreadCount > 0 ? unreadCount : replies.length + otherMail.length}
                            highlight={unreadCount > 0}
                            active={folder === 'inbox'}
                            onClick={() => setFolder('inbox')}
                        />
                    </PaneHeader>

                    {folder === 'inbox' && (
                        <InboxList
                            replies={replies}
                            otherMail={otherMail}
                            selectedId={selectedReplyId}
                            onSelect={openReply}
                            loadError={repliesError}
                            checkError={checkError}
                            isChecking={isChecking}
                            lastChecked={lastChecked}
                            onRefresh={checkInbox}
                        />
                    )}
                    {folder === 'sent' && (
                        <SentList
                            emails={emails}
                            replyCounts={replyCounts}
                            selectedId={selectedEmailId}
                            onSelect={setSelectedEmailId}
                            isLoading={false}
                            loadError={emailsError}
                        />
                    )}
                    {folder === 'suppliers' && (
                        <SupplierList
                            suppliers={suppliers}
                            pickedIds={pickedIds}
                            onToggle={toggleSupplier}
                            lastEmailed={lastEmailed}
                            isLoading={false}
                            loadError={suppliersError}
                            canAddSuppliers={can('create-suppliers')}
                            disabled={isSending || !canSend}
                        />
                    )}
                </section>

                {/* The email being written or read */}
                <section className="flex min-h-[32rem] flex-col lg:min-h-0">{rightPane}</section>
            </div>
        </div>
    );
}
