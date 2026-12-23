import {
    ArrowRight,
    Check,
    ClipboardList,
    CornerDownLeft,
    Factory,
    History,
    Inbox,
    LayoutGrid,
    Loader2,
    MailCheck,
    Search,
    Send,
    ShieldCheck,
    Store,
    Tags,
    Truck,
    User,
    Users,
    X,
} from 'lucide-react';
import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';

import { navSections } from '@/components/app-sidebar';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';

import { searchEverything } from './api';

// The server is asked once the user pauses typing this long.
const SEARCH_DELAY_MS = 250;
const RECENT_KEY = 'globalSearch.recent';
const MAX_RECENT = 6;

const KIND_ICONS = {
    page: LayoutGrid,
    order: ClipboardList,
    customer: Users,
    buying_office: Store,
    supplier: Truck,
    fabric_mill: Factory,
    category: Tags,
    user: User,
    sent_email: Send,
    received_email: Inbox,
    approval_email: MailCheck,
    role: ShieldCheck,
};

const TONES = {
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    amber: 'bg-amber-50 text-amber-700 ring-amber-200',
    blue: 'bg-blue-50 text-blue-700 ring-blue-200',
    red: 'bg-red-50 text-red-700 ring-red-200',
    violet: 'bg-violet-50 text-violet-700 ring-violet-200',
    sky: 'bg-sky-50 text-sky-700 ring-sky-200',
    slate: 'bg-slate-100 text-slate-600 ring-slate-200',
};

// How each part of what the server understood is coloured.
const UNDERSTOOD_TONES = { order: 'blue', field: 'violet', date: 'emerald', status: 'amber', email: 'sky', kind: 'slate', mine: 'slate', text: 'slate' };

// The words around what is asked ("i am searching for ... list"): left out of page names, as the server leaves them out (SearchQuery::STOP_WORDS).
const STOP_WORDS = new Set([
    'a', 'about', 'all', 'am', 'an', 'and', 'any', 'are', 'at', 'be', 'between', 'by', 'can', 'check', 'could',
    'detail', 'details', 'display', 'do', 'does', 'find', 'finding', 'for', 'from', 'get', 'give', 'go', 'has',
    'have', 'here', 'how', 'i', "i'm", 'im', 'in', 'info', 'information', 'is', 'it', 'latest', 'let', 'lets',
    'list', 'lists', 'look', 'looking', 'me', 'named', 'called', 'need', 'of', 'on', 'open', 'or', 'page', 'please',
    'pls', 'plz', 'recent', 'search', 'searching', 'see', 'show', 'some', 'tell', 'that', 'the', 'there', 'these',
    'this', 'those', 'to', 'up', 'us', 'view', 'want', 'wanna', 'was', 'we', 'were', 'what', 'where', 'which',
    'who', 'whose', 'will', 'with', 'would', 'you', 'your', 'my', 'mine',
]);

// The page of each list the server may be asked for by name ("supplier" is the Supplier page).
const KIND_PAGES = {
    orders: '/order',
    customers: '/customer',
    buying_offices: '/buying-office',
    suppliers: '/supplier',
    fabric_mills: '/fabric-mill',
    categories: '/supplier-category',
    users: '/users',
    emails: '/email',
    roles: '/roles',
};

// What one can type, shown before anything is typed. Picking one searches it.
const EXAMPLES = [
    { query: '#12', hint: 'An order by its number' },
    { query: 'style 34', hint: 'A style' },
    { query: 'customer: H&M', hint: 'One field: style, item, customer, buyer, office, supplier, mill, merchandiser, category, email, phone' },
    { query: 'missing sourcing', hint: 'Where orders stand: pending approval, approved, in progress, IE / CAD / sample pending' },
    { query: '1 dec to 15 dec', hint: 'Dates: 22/12/2026, 22-Dec-2026, today, last month' },
    { query: 'my orders', hint: 'What you created or sent' },
    { query: '@gmail.com', hint: 'An email address, or part of one' },
    { query: 'supplier list', hint: 'One list, all of it: orders, customers, suppliers, mills, users, emails' },
    { query: 'i am searching for style 34', hint: 'A sentence works too: only what is asked is searched' },
];

const escapeRegExp = (value) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const isTyping = (element) =>
    Boolean(element) && (element.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(element.tagName));

function readRecent() {
    try {
        const saved = JSON.parse(window.localStorage.getItem(RECENT_KEY) || '[]');
        return Array.isArray(saved) ? saved.filter((item) => typeof item === 'string').slice(0, MAX_RECENT) : [];
    } catch {
        return [];
    }
}

/** The text with the words searched for marked. */
function Highlight({ text, words }) {
    if (!text || words.length === 0) {
        return text ?? null;
    }

    const parts = String(text).split(new RegExp(`(${words.map(escapeRegExp).join('|')})`, 'gi'));

    return parts.map((part, index) =>
        index % 2 === 1 ? (
            <mark key={index} className="rounded bg-amber-100 px-0.5 text-inherit">
                {part}
            </mark>
        ) : (
            <Fragment key={index}>{part}</Fragment>
        ),
    );
}

function Pill({ tone = 'slate', className, children }) {
    return (
        <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset', TONES[tone] ?? TONES.slate, className)}>
            {children}
        </span>
    );
}

/** One result: what it is, why it matched, and the pages for it. */
function ResultRow({ item, index, active, words, onOpen, onAction, onHover }) {
    const Icon = item.icon ?? KIND_ICONS[item.kind] ?? Search;

    return (
        <li
            id={`global-search-item-${index}`}
            role="option"
            aria-selected={active}
            onMouseMove={() => onHover(index)}
            className={cn('group rounded-xl px-3 py-2.5 transition', active ? 'bg-blue-50 ring-1 ring-inset ring-blue-200' : 'hover:bg-slate-50')}
        >
            <div className="flex items-start gap-3">
                <button type="button" onClick={() => onOpen(item)} className="flex min-w-0 flex-1 items-start gap-3 text-left">
                    <span
                        className={cn(
                            'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                            item.exact ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500',
                        )}
                    >
                        <Icon className="h-4 w-4" />
                    </span>
                    <span className="min-w-0 flex-1">
                        <span className="flex flex-wrap items-center gap-1.5">
                            <span className="truncate text-sm font-semibold text-slate-900">
                                <Highlight text={item.title} words={words} />
                            </span>
                            {item.exact && (
                                <Pill tone="blue">
                                    <Check className="h-3 w-3" /> Exact match
                                </Pill>
                            )}
                            {(item.badges ?? []).map((badge) => (
                                <Pill key={badge.label} tone={badge.tone}>
                                    {badge.label}
                                </Pill>
                            ))}
                        </span>
                        {item.subtitle && (
                            <span className="mt-0.5 block truncate text-xs text-slate-500">
                                <Highlight text={item.subtitle} words={words} />
                            </span>
                        )}
                        {(item.matched ?? []).length > 0 && (
                            <span className="mt-1.5 flex flex-wrap gap-1">
                                {item.matched.map((match) => (
                                    <span key={match.label} className="max-w-full truncate rounded-md bg-white px-1.5 py-0.5 text-[11px] text-slate-600 ring-1 ring-inset ring-slate-200">
                                        <span className="text-slate-400">{match.label}:</span> <Highlight text={match.value} words={words} />
                                    </span>
                                ))}
                            </span>
                        )}
                        {item.steps && (
                            <span className="mt-1.5 flex flex-wrap items-center gap-2 text-[11px]">
                                {item.steps.map((step) => (
                                    <span key={step.label} className={cn('inline-flex items-center gap-1', step.done ? 'text-emerald-700' : 'text-slate-400')}>
                                        {step.done ? <Check className="h-3 w-3" /> : <span className="h-1.5 w-1.5 rounded-full bg-current" />}
                                        {step.label} {step.done ? 'done' : 'pending'}
                                    </span>
                                ))}
                            </span>
                        )}
                    </span>
                </button>
                {active && <CornerDownLeft className="mt-2 h-4 w-4 shrink-0 text-blue-500" aria-hidden />}
            </div>
            {(item.actions ?? []).length > 0 && (
                <div className="mt-2 flex flex-wrap gap-1.5 pl-11">
                    {item.actions.map((action) => (
                        <button
                            key={action.label}
                            type="button"
                            onClick={() => onAction(item, action)}
                            className="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-[11px] font-medium text-slate-600 ring-1 ring-inset ring-slate-200 hover:text-blue-600 hover:ring-blue-300"
                        >
                            {action.query ? <Search className="h-3 w-3" /> : <ArrowRight className="h-3 w-3" />}
                            {action.label}
                        </button>
                    ))}
                </div>
            )}
        </li>
    );
}

/**
 * The search box at the top of every page (Ctrl+K or "/" opens it). What is
 * typed is read by the server first: an order number ("#12"), a field and
 * its value ("style 34", "customer: H&M"), dates, an email address, where
 * orders stand ("missing sourcing"), or words. It shows how it read it, then
 * everything the user may see that matches, exact matches first, each with
 * why it matched and the pages it can be opened on. Menu pages whose names
 * match are listed too.
 */
export function GlobalSearch() {
    const navigate = useNavigate();
    const { can, user } = useAppContext();
    const inputRef = useRef(null);

    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [result, setResult] = useState(null);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState('');
    const [active, setActive] = useState(0);
    const [recent, setRecent] = useState(readRecent);

    // As the server reads it, so its answer can be matched to what is typed.
    const query = text.trim().replace(/\s+/g, ' ');

    // Ctrl+K (or Cmd+K) opens and closes it anywhere; "/" opens it when not typing elsewhere.
    useEffect(() => {
        const onKeyDown = (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setOpen((previous) => !previous);
            } else if (event.key === '/' && !isTyping(event.target)) {
                event.preventDefault();
                setOpen(true);
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    // Ask the server once typing pauses; a newer search cancels the one before.
    useEffect(() => {
        if (!open) {
            return undefined;
        }
        if (!query) {
            setResult(null);
            setError('');
            setIsLoading(false);
            return undefined;
        }

        const controller = new AbortController();
        setIsLoading(true);
        const timer = setTimeout(async () => {
            try {
                const payload = await searchEverything(query, controller.signal);
                setResult(payload);
                setError('');
                setActive(0);
            } catch (searchError) {
                if (searchError.name !== 'AbortError') {
                    setError(searchError.message || 'The search failed. Try again.');
                }
            } finally {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            }
        }, SEARCH_DELAY_MS);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, open]);

    // The menu pages: the one for the list asked for by name first ("i am searching for supplier"),
    // then those whose name (or section) has every word typed, the words around it left out.
    const pages = useMemo(() => {
        const words = query
            .toLowerCase()
            .split(/\s+/)
            .map((word) => word.replace(/^[,.?!]+|[,.?!]+$/g, ''))
            .filter((word) => word && !STOP_WORDS.has(word));
        const asked = result?.query === query ? (result.understood ?? []).find((part) => part.type === 'kind')?.key : null;
        const listPage = KIND_PAGES[asked] ?? null;
        if (words.length === 0 && !listPage) {
            return [];
        }

        // "suppliers" names the Supplier page too.
        const has = (name, word) => name.includes(word) || (word.length > 3 && word.endsWith('s') && name.includes(word.slice(0, -1)));

        return navSections
            .flatMap((section) => section.items.map((item) => ({ ...item, section: section.label })))
            .filter((item) => (!item.permission || can(item.permission)) && (!item.superAdminOnly || Boolean(user?.is_super_admin)))
            .filter((item) => item.path === listPage || (words.length > 0 && words.every((word) => has(`${item.title} ${item.section}`.toLowerCase(), word))))
            .sort((a, b) => Number(b.path === listPage) - Number(a.path === listPage))
            .slice(0, 4)
            .map((item) => ({ kind: 'page', id: item.path, title: item.title, subtitle: `${item.section} · page`, url: item.path, icon: item.icon }));
    }, [query, result, can, user]);

    const groups = useMemo(() => {
        const found = result && query ? result.groups : [];
        return [...(pages.length > 0 ? [{ key: 'pages', label: 'Pages', total: pages.length, items: pages }] : []), ...found];
    }, [pages, result, query]);

    const flat = useMemo(() => groups.flatMap((group) => group.items), [groups]);

    // The words to mark in the results: what the server read as words, values and the order number.
    const words = useMemo(
        () =>
            (result?.understood ?? [])
                .flatMap((part) => {
                    if (part.type === 'text') return part.value.split(' + ');
                    if (['field', 'email', 'order'].includes(part.type)) return [part.value];
                    return [];
                })
                .filter((word) => word.trim().length > 0),
        [result],
    );

    useEffect(() => {
        setActive((previous) => Math.min(previous, Math.max(flat.length - 1, 0)));
    }, [flat.length]);

    useEffect(() => {
        document.getElementById(`global-search-item-${active}`)?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    const remember = useCallback((searched) => {
        if (!searched) return;
        setRecent((previous) => {
            const next = [searched, ...previous.filter((item) => item.toLowerCase() !== searched.toLowerCase())].slice(0, MAX_RECENT);
            try {
                window.localStorage.setItem(RECENT_KEY, JSON.stringify(next));
            } catch {
                // Private browsing: just not remembered.
            }
            return next;
        });
    }, []);

    const go = (url) => {
        remember(query);
        setOpen(false);
        navigate(url);
    };

    const searchFor = (value) => {
        setText(value);
        setActive(0);
        inputRef.current?.focus();
    };

    const onAction = (item, action) => (action.query ? searchFor(action.query) : go(action.url));

    const onKeyDown = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActive((previous) => Math.min(previous + 1, flat.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((previous) => Math.max(previous - 1, 0));
        } else if (event.key === 'Enter' && flat[active]) {
            event.preventDefault();
            go(flat[active].url);
        }
    };

    const understood = result && query ? result.understood : [];
    // Words found in no record, left out so the rest could be found.
    const ignored = result && query ? result.ignored ?? [] : [];
    const isStale = isLoading || (result && result.query !== query);
    let index = -1;

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="flex h-9 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm text-slate-500 transition hover:border-slate-300 hover:bg-white sm:w-full sm:max-w-md"
                aria-label="Search"
            >
                <Search className="h-4 w-4 shrink-0" />
                <span className="hidden flex-1 truncate text-left sm:block">Search orders, styles, customers, suppliers, emails…</span>
                <kbd className="hidden shrink-0 rounded-md border border-slate-200 bg-white px-1.5 py-0.5 font-sans text-[11px] font-medium text-slate-500 md:inline-block">
                    Ctrl K
                </kbd>
            </button>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent
                    showCloseButton={false}
                    className="top-[8%] translate-y-0 gap-0 overflow-hidden rounded-2xl p-0 sm:max-w-2xl"
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        inputRef.current?.focus();
                        inputRef.current?.select();
                    }}
                >
                    <DialogTitle className="sr-only">Search</DialogTitle>
                    <DialogDescription className="sr-only">
                        Type an order number, a style, a name, an email address, a date or where orders stand. Use the arrow keys to pick a result and Enter to open it.
                    </DialogDescription>

                    <div className="flex items-center gap-3 border-b border-slate-100 px-4">
                        {isLoading ? <Loader2 className="h-5 w-5 shrink-0 animate-spin text-blue-500" /> : <Search className="h-5 w-5 shrink-0 text-slate-400" />}
                        <input
                            ref={inputRef}
                            value={text}
                            onChange={(event) => setText(event.target.value)}
                            onKeyDown={onKeyDown}
                            placeholder="Search: #12, style 34, customer: H&M, missing sourcing, 22 Dec 2026…"
                            className="h-14 min-w-0 flex-1 bg-transparent text-[15px] text-slate-900 outline-none placeholder:text-slate-400"
                            role="combobox"
                            aria-expanded={flat.length > 0}
                            aria-controls="global-search-results"
                            aria-activedescendant={flat[active] ? `global-search-item-${active}` : undefined}
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={200}
                        />
                        {text && (
                            <button type="button" onClick={() => searchFor('')} className="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Clear">
                                <X className="h-4 w-4" />
                            </button>
                        )}
                        <kbd className="hidden rounded-md border border-slate-200 px-1.5 py-0.5 font-sans text-[11px] text-slate-400 sm:inline-block">Esc</kbd>
                    </div>

                    {understood.length > 0 && (
                        <div className="flex flex-wrap items-center gap-1.5 border-b border-slate-100 bg-slate-50/70 px-4 py-2">
                            <span className="text-[11px] font-medium uppercase tracking-wide text-slate-400">Looking for</span>
                            {understood.map((part, partIndex) => (
                                <Pill key={partIndex} tone={UNDERSTOOD_TONES[part.type]}>
                                    <span className="opacity-70">{part.label}:</span> {part.value}
                                </Pill>
                            ))}
                            {ignored.length > 0 && (
                                <span className="text-[11px] text-amber-700">
                                    Left out, found nowhere: {ignored.map((word) => `“${word}”`).join(', ')}
                                </span>
                            )}
                        </div>
                    )}

                    <div id="global-search-results" role="listbox" className={cn('max-h-[62vh] overflow-y-auto p-2 transition-opacity', isStale && 'opacity-70')}>
                        {!query && (
                            <div className="space-y-4 p-2">
                                {recent.length > 0 && (
                                    <section>
                                        <p className="mb-2 px-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Recent</p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {recent.map((item) => (
                                                <button
                                                    key={item}
                                                    type="button"
                                                    onClick={() => searchFor(item)}
                                                    className="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs text-slate-700 hover:bg-blue-50 hover:text-blue-700"
                                                >
                                                    <History className="h-3 w-3" /> {item}
                                                </button>
                                            ))}
                                        </div>
                                    </section>
                                )}
                                <section>
                                    <p className="mb-2 px-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400">What you can type</p>
                                    <ul className="grid gap-1 sm:grid-cols-2">
                                        {EXAMPLES.map((example) => (
                                            <li key={example.query}>
                                                <button
                                                    type="button"
                                                    onClick={() => searchFor(example.query)}
                                                    className="w-full rounded-lg px-2.5 py-2 text-left hover:bg-slate-50"
                                                >
                                                    <code className="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-800">{example.query}</code>
                                                    <span className="mt-1 block text-xs text-slate-500">{example.hint}</span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            </div>
                        )}

                        {query && error && <p className="px-3 py-6 text-center text-sm text-red-600">{error}</p>}

                        {query && !error && !isStale && groups.length === 0 && (
                            <div className="px-3 py-10 text-center">
                                <p className="text-sm font-medium text-slate-700">Nothing matches “{query}”.</p>
                                <p className="mt-1 text-xs text-slate-500">
                                    Every part of the search must match. Try fewer words, or one field, such as <code>style 34</code> or <code>customer: name</code>.
                                </p>
                            </div>
                        )}

                        {query &&
                            groups.map((group) => (
                                <section key={group.key} className="mb-2">
                                    <div className="flex items-center justify-between px-3 pb-1 pt-2">
                                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                            {group.label} <span className="font-normal normal-case text-slate-400">· {group.total} found</span>
                                        </p>
                                        {group.url && group.total > group.items.length && (
                                            <button type="button" onClick={() => go(group.url)} className="text-[11px] font-medium text-blue-600 hover:underline">
                                                Showing {group.items.length} · open the list
                                            </button>
                                        )}
                                    </div>
                                    <ul className="space-y-0.5">
                                        {group.items.map((item) => {
                                            index += 1;
                                            return (
                                                <ResultRow
                                                    key={`${item.kind}-${item.id}`}
                                                    item={item}
                                                    index={index}
                                                    active={index === active}
                                                    words={item.kind === 'page' ? [] : words}
                                                    onOpen={(picked) => go(picked.url)}
                                                    onAction={onAction}
                                                    onHover={setActive}
                                                />
                                            );
                                        })}
                                    </ul>
                                </section>
                            ))}
                    </div>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 bg-slate-50/70 px-4 py-2 text-[11px] text-slate-500">
                        <span>
                            <kbd className="font-sans font-semibold">↑ ↓</kbd> move
                        </span>
                        <span>
                            <kbd className="font-sans font-semibold">Enter</kbd> open
                        </span>
                        <span>
                            <kbd className="font-sans font-semibold">Esc</kbd> close
                        </span>
                        <span className="ml-auto hidden sm:inline">
                            Narrow it with <code>field: value</code>, e.g. <code>supplier: ykk</code>
                        </span>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
