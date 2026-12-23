import { ArrowUpRight, Inbox, Loader2, Mail, RefreshCw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import { LoadingState } from '@/components/layout/page';
import ReplyComposer from '@/components/mailbox/replyComposer';
import { ReplyButtons, canAnswerEmail, useReplyDraft } from '@/components/mailbox/useReplyDraft';
import { ReplyCard } from '@/components/supplierMail/inboxList';
import { CardList, EmptyPane, FolderTab, ListToolbar, PaneHeader, Tag, plural, timeAgo } from '@/components/supplierMail/mailParts';
import ReplyPane from '@/components/supplierMail/replyPane';
import SentEmailPane from '@/components/supplierMail/sentEmailPane';
import { SentCard } from '@/components/supplierMail/sentList';
import { Button } from '@/components/ui/button';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';

import { checkInbox, fetchInbox, fetchSent, fetchSentEmail, inboxFileUrl, markInboxEmailRead } from './api';
import { mergeById, useMailList } from './useMailList';

// While the page is open, new mail is looked for this often.
const INBOX_CHECK_MS = 2 * 60 * 1000;

const INBOX_TABS = [
    { value: 'all', label: 'All' },
    { value: 'unread', label: 'Unread' },
];

const SENT_TABS = [
    { value: 'all', label: 'All' },
    { value: 'mine', label: 'Mine' },
    { value: 'failed', label: 'Failed' },
];

const orderName = (order) => `Style ${order.style}${order.item_name ? ` · ${order.item_name}` : ''}`;

// Newest first, as the server sorts them.
const byReceived = (a, b) =>
    new Date(b.received_at ?? 0).getTime() - new Date(a.received_at ?? 0).getTime() || b.id - a.id;

/** The order an email is about: a link to the order's email page, for those who may open it. */
function OrderLink({ order, canOpen }) {
    if (!order) {
        return null;
    }

    if (!canOpen) {
        return <span className="truncate text-xs font-medium text-slate-500">{orderName(order)}</span>;
    }

    return (
        <Button asChild variant="outline" size="sm" className="h-9 rounded-lg">
            <Link to={`/order/${order.id}/email-suppliers`} title="Open this order's email page">
                {orderName(order)} <ArrowUpRight className="h-4 w-4" />
            </Link>
        </Button>
    );
}

/** The search, tabs, status line and cards of one folder, with "Load older emails" at the bottom. */
function FolderList({ list, tabs, status, statusIsError, onRefresh, isRefreshing, empty, children }) {
    return (
        <>
            <ListToolbar search={list.searchText} onSearch={list.setSearchText} tabs={tabs} tab={list.filter} onTab={list.setFilter} />

            <div className="-mt-1 flex items-center gap-2 px-4 pb-2 text-xs">
                <span className={cn('min-w-0 flex-1 truncate', statusIsError ? 'text-amber-700' : 'text-slate-500')} title={status || undefined}>
                    {status}
                </span>
                <button
                    type="button"
                    onClick={onRefresh}
                    disabled={isRefreshing}
                    className="inline-flex shrink-0 items-center gap-1 rounded-md px-1.5 py-1 font-medium text-slate-600 hover:bg-slate-100 hover:text-blue-600 disabled:opacity-50"
                >
                    <RefreshCw className={cn('h-3.5 w-3.5', isRefreshing && 'animate-spin')} /> Refresh
                </button>
            </div>

            <CardList empty={empty}>
                {children}
                {list.hasMore && (
                    <button
                        type="button"
                        onClick={list.loadMore}
                        disabled={list.isLoadingMore}
                        className="flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 p-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50 hover:text-blue-600 disabled:opacity-60"
                    >
                        {list.isLoadingMore && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                        {list.isLoadingMore ? 'Loading...' : 'Load older emails'}
                    </button>
                )}
            </CardList>
        </>
    );
}

/**
 * Every email in one place, laid out like a mail app. The Inbox is everything
 * that reached the company mailbox (supplier replies and other mail); Sent is
 * every email sent to suppliers from any order. Each email names the order it
 * is about. New emails are written from an order's email-suppliers page.
 */
export default function Mailbox() {
    const { setPageTitle, can, user } = useAppContext();
    // Opening an order's email page and sending email both need this.
    const canOpenOrders = can('update-orders');
    const canReply = can('update-orders');
    const ownAddress = user?.email;

    const [folder, setFolder] = useState('inbox');
    const [unreadCount, setUnreadCount] = useState(0);
    // The Inbox email open on the right, and the sent email ({ id, email, replies, isLoading }).
    const [openReply, setOpenReply] = useState(null);
    const [openSent, setOpenSent] = useState(null);

    const [isChecking, setIsChecking] = useState(false);
    const [checkError, setCheckError] = useState('');
    const [lastChecked, setLastChecked] = useState(null);
    const checkingRef = useRef(false);
    // Every Inbox email seen so far, so a check can tell which ones are new.
    const knownIdsRef = useRef(new Set());

    const rememberInbox = useCallback((payload) => {
        (payload?.emails ?? []).forEach((email) => knownIdsRef.current.add(email.id));
        if (typeof payload?.unread_count === 'number') {
            setUnreadCount(payload.unread_count);
        }
    }, []);

    const inbox = useMailList(fetchInbox, rememberInbox);
    const sent = useMailList(fetchSent);

    useEffect(() => {
        setPageTitle('Email');
    }, [setPageTitle]);

    // The search and filter a check lists the Inbox with.
    const inboxQueryRef = useRef({ search: '', filter: 'all' });
    useEffect(() => {
        inboxQueryRef.current = { search: inbox.search, filter: inbox.filter };
    }, [inbox.search, inbox.filter]);

    const { setEmails: setInboxEmails } = inbox;
    const { setEmails: setSentEmails } = sent;

    // Asks the server to read new mail, then adds what arrived to the top of the Inbox.
    const checkNow = useCallback(async () => {
        if (checkingRef.current) {
            return;
        }

        checkingRef.current = true;
        setIsChecking(true);
        const query = inboxQueryRef.current;

        try {
            const result = await checkInbox(query);
            const fresh = Array.isArray(result?.emails) ? result.emails : [];
            const arrived = fresh.filter((email) => !knownIdsRef.current.has(email.id));

            rememberInbox(result);
            setCheckError(result?.error || '');

            // A list for another search or filter is being loaded instead.
            const current = inboxQueryRef.current;
            if (current.search === query.search && current.filter === query.filter) {
                setInboxEmails((previous) => mergeById(fresh, previous).sort(byReceived));
            }

            if (arrived.length === 1) {
                toast.info(`New email from ${arrived[0].from_name || arrived[0].from_address}.`);
            } else if (arrived.length > 1) {
                toast.info(`${plural(arrived.length, 'new email')} in the Inbox.`);
            }
        } catch (error) {
            setCheckError(error.message || 'Could not check the mailbox for new mail.');
        } finally {
            checkingRef.current = false;
            setIsChecking(false);
            setLastChecked(new Date());
        }
    }, [rememberInbox, setInboxEmails]);

    // Once the Inbox has loaded, look for new mail, then again every two minutes.
    const startedRef = useRef(false);
    useEffect(() => {
        if (inbox.isLoading || startedRef.current) {
            return;
        }
        startedRef.current = true;
        checkNow();
    }, [inbox.isLoading, checkNow]);

    useEffect(() => {
        const timer = setInterval(checkNow, INBOX_CHECK_MS);
        return () => clearInterval(timer);
    }, [checkNow]);

    // Opens an Inbox email, marking it read.
    const openInboxEmail = (email) => {
        setFolder('inbox');

        if (email.read_at) {
            setOpenReply(email);
            return;
        }

        const readAt = new Date().toISOString();
        const markRead = (item) => (item.id === email.id ? { ...item, read_at: readAt } : item);
        setOpenReply({ ...email, read_at: readAt });
        setInboxEmails((previous) => previous.map(markRead));
        setOpenSent((previous) => (previous ? { ...previous, replies: previous.replies.map(markRead) } : previous));
        setUnreadCount((count) => Math.max(0, count - 1));

        // If this fails, the email just shows as unread again after the next check.
        markInboxEmailRead(email.id)
            .then((result) => {
                if (typeof result?.unread_count === 'number') {
                    setUnreadCount(result.unread_count);
                }
            })
            .catch(() => {});
    };

    // Opens a sent email, loading the replies to it.
    const openSentEmail = async (id) => {
        setFolder('sent');
        const listed = sent.emails.find((email) => email.id === id) ?? null;
        setOpenSent({ id, email: listed, replies: [], isLoading: true });

        try {
            const result = await fetchSentEmail(id);
            setOpenSent((previous) =>
                previous?.id === id ? { id, email: result.email, replies: result.replies ?? [], isLoading: false } : previous,
            );
        } catch (error) {
            toast.error(error.message || 'Failed to load the email.');
            setOpenSent((previous) => (previous?.id === id ? { ...previous, isLoading: false } : previous));
        }
    };

    // A link from the search box: ?folder=sent&open=12 opens that sent email;
    // ?folder=inbox&open=7&search=... searches the Inbox, then opens it there.
    const [searchParams, setSearchParams] = useSearchParams();
    const linkedInboxRef = useRef(null);
    const { setSearchText: searchInbox } = inbox;
    const { setSearchText: searchSent } = sent;
    useEffect(() => {
        const wanted = searchParams.get('folder');
        if (!wanted) {
            return;
        }

        const id = Number(searchParams.get('open')) || null;
        const search = searchParams.get('search') || '';
        setSearchParams({}, { replace: true });

        if (wanted === 'sent') {
            setFolder('sent');
            if (search) searchSent(search);
            if (id) openSentEmail(id);
        } else {
            setFolder('inbox');
            if (search) searchInbox(search);
            linkedInboxRef.current = id;
        }
        // Only a new link counts, not the functions changing on each render.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [searchParams]);

    // The Inbox email the link named, opened once the list shows it.
    useEffect(() => {
        const id = linkedInboxRef.current;
        if (!id || inbox.isLoading) {
            return;
        }

        const email = inbox.emails.find((item) => item.id === id);
        if (email) {
            linkedInboxRef.current = null;
            openInboxEmail(email);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [inbox.emails, inbox.isLoading]);

    // The Sent folder lists a reply, if it fits the folder's current tab.
    const addToSent = (email) => {
        if (!sent.search && (sent.filter === 'all' || (sent.filter === 'mine' && email.status === 'sent') || (sent.filter === 'failed' && email.status === 'failed'))) {
            setSentEmails((previous) => mergeById([email], previous));
        }
    };

    // Answering an Inbox email, under it.
    const { draft, startReply, changeDraft, discardDraft, sendReply } = useReplyDraft({
        ownAddress,
        onSent: (email, replyId) => {
            addToSent(email);
            const markAnswered = (item) => (item.id === replyId ? { ...item, answered: true } : item);
            setInboxEmails((previous) => previous.map(markAnswered));
            setOpenReply((previous) => (previous ? markAnswered(previous) : previous));
        },
        onSaved: addToSent,
    });

    let inboxStatus = '';
    if (checkError) {
        inboxStatus = checkError;
    } else if (isChecking) {
        inboxStatus = 'Checking the mailbox...';
    } else if (lastChecked) {
        inboxStatus = `Checked ${timeAgo(lastChecked)}`;
    }

    // What an empty list says instead.
    let inboxEmpty = null;
    if (inbox.emails.length > 0) {
        inboxEmpty = null;
    } else if (inbox.isLoading) {
        inboxEmpty = 'Loading emails...';
    } else if (inbox.error) {
        inboxEmpty = inbox.error;
    } else if (inbox.search) {
        inboxEmpty = 'No emails match your search.';
    } else if (inbox.filter === 'unread') {
        inboxEmpty = 'No unread emails.';
    } else {
        inboxEmpty = 'The mailbox is empty. Supplier replies, and any other mail to the company mailbox, show up here.';
    }

    let sentEmpty = null;
    if (sent.emails.length > 0) {
        sentEmpty = null;
    } else if (sent.isLoading) {
        sentEmpty = 'Loading sent emails...';
    } else if (sent.error) {
        sentEmpty = sent.error;
    } else if (sent.search) {
        sentEmpty = 'No emails match your search.';
    } else if (sent.filter === 'failed') {
        sentEmpty = 'No failed emails.';
    } else if (sent.filter === 'mine') {
        sentEmpty = 'You have not sent any emails yet.';
    } else {
        sentEmpty = 'Nothing sent yet. To email suppliers, open an approved order and pick "Email suppliers".';
    }

    let rightPane;
    if (folder === 'inbox' && openReply) {
        // Mail with no usable sender address cannot be answered.
        const canAnswer = canReply && canAnswerEmail(openReply);
        const isDrafting = draft?.replyId === openReply.id;

        const replyButtons = canAnswer && (
            <ReplyButtons email={openReply} ownAddress={ownAddress} onReply={(mode) => startReply(openReply, mode)} />
        );

        rightPane = (
            <ReplyPane
                key={openReply.id}
                reply={openReply}
                email={openReply.in_reply_to}
                onOpenEmail={openSentEmail}
                fileUrl={(reply, index) => inboxFileUrl(reply.id, index)}
                composeButton={
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {!isDrafting && replyButtons}
                        <OrderLink order={openReply.order} canOpen={canOpenOrders} />
                    </div>
                }
            >
                {isDrafting ? (
                    <ReplyComposer
                        draft={draft}
                        senderName={openReply.from_name || openReply.from_address}
                        fromEmail={user?.email}
                        onChange={changeDraft}
                        onDiscard={discardDraft}
                        onSubmit={sendReply}
                    />
                ) : (
                    canAnswer && <div className="flex flex-wrap gap-2 border-t border-slate-100 pt-4">{replyButtons}</div>
                )}
            </ReplyPane>
        );
    } else if (folder === 'sent' && openSent?.email) {
        rightPane = (
            <SentEmailPane
                email={openSent.email}
                replies={openSent.replies}
                onOpenReply={openInboxEmail}
                canSend={false}
                composeButton={<OrderLink order={openSent.email.order} canOpen={canOpenOrders} />}
            />
        );
    } else if (folder === 'sent' && openSent?.isLoading) {
        rightPane = <LoadingState label="Loading email..." />;
    } else {
        rightPane = (
            <>
                <PaneHeader>
                    <span className="text-sm font-medium text-slate-500">{folder === 'inbox' ? 'Inbox' : 'Sent'}</span>
                </PaneHeader>
                <EmptyPane
                    icon={folder === 'inbox' ? Inbox : Mail}
                    title="No email selected"
                    description={
                        folder === 'inbox'
                            ? 'Pick an email from the list to read it.'
                            : 'Pick a sent email from the list to read it. New emails are written from an order\'s "Email suppliers" page.'
                    }
                />
            </>
        );
    }

    return (
        <div className="grid overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:h-[calc(100svh-6.5rem)] lg:grid-cols-[380px_minmax(0,1fr)] lg:grid-rows-1">
            {/* Inbox or sent emails */}
            <section className="flex min-h-[26rem] flex-col border-b border-slate-200 lg:min-h-0 lg:border-b-0 lg:border-r">
                <PaneHeader className="justify-start gap-4 px-4">
                    <FolderTab
                        label="Inbox"
                        count={unreadCount > 0 ? unreadCount : null}
                        highlight={unreadCount > 0}
                        active={folder === 'inbox'}
                        onClick={() => setFolder('inbox')}
                    />
                    <FolderTab label="Sent" active={folder === 'sent'} onClick={() => setFolder('sent')} />
                </PaneHeader>

                {folder === 'inbox' ? (
                    <FolderList
                        list={inbox}
                        tabs={INBOX_TABS}
                        status={inboxStatus}
                        statusIsError={Boolean(checkError)}
                        onRefresh={checkNow}
                        isRefreshing={isChecking}
                        empty={inboxEmpty}
                    >
                        {inbox.emails.map((email) => (
                            <ReplyCard
                                key={email.id}
                                reply={email}
                                selected={openReply?.id === email.id}
                                onSelect={openInboxEmail}
                                tags={
                                    email.order || email.answered ? (
                                        <>
                                            {email.answered && <Tag tone="dark">replied</Tag>}
                                            {email.order && <Tag>{orderName(email.order)}</Tag>}
                                        </>
                                    ) : null
                                }
                            />
                        ))}
                    </FolderList>
                ) : (
                    <FolderList
                        list={sent}
                        tabs={SENT_TABS}
                        status={sent.isLoading ? 'Loading...' : ''}
                        onRefresh={sent.reload}
                        isRefreshing={sent.isLoading}
                        empty={sentEmpty}
                    >
                        {sent.emails.map((email) => (
                            <SentCard
                                key={email.id}
                                email={email}
                                replyCount={email.reply_count}
                                selected={openSent?.id === email.id}
                                onSelect={() => openSentEmail(email.id)}
                                tags={email.order ? <Tag>{orderName(email.order)}</Tag> : null}
                            />
                        ))}
                    </FolderList>
                )}
            </section>

            {/* The email being read */}
            <section className="flex min-h-[32rem] flex-col lg:min-h-0">{rightPane}</section>
        </div>
    );
}
