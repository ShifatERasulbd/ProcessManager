import { SearchInput } from '@/components/layout/page';
import { cn } from '@/lib/utils';

/** "just now", "5 minutes ago", "3 days ago"... */
export function timeAgo(value) {
    if (!value) {
        return '';
    }

    const seconds = Math.round((new Date(value).getTime() - Date.now()) / 1000);
    const steps = [
        ['year', 31536000],
        ['month', 2592000],
        ['week', 604800],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
    ];

    if (Math.abs(seconds) < 60) {
        return 'just now';
    }

    const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
    const [unit, size] = steps.find(([, length]) => Math.abs(seconds) >= length);
    return format.format(Math.round(seconds / size), unit);
}

/** "13 Dec 2026, 4:05 PM" */
export function formatDateTime(value) {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

/** "1 file", "2 files"; irregular ones pass their plural ("2 replies"). */
export const plural = (count, noun, nouns = `${noun}s`) => `${count} ${count === 1 ? noun : nouns}`;

/** "Alpha Fabrics, bob@example.com" for an email's To list. */
export function recipientNames(recipients = []) {
    return recipients.map((recipient) => recipient.name || recipient.email).join(', ');
}

/** "Alpha Fabrics <sales@alpha.test>, bob@example.com" for [{ email, name }]. */
export function addressList(addresses = []) {
    return addresses.map((address) => (address.name ? `${address.name} <${address.email}>` : address.email)).join(', ');
}

// Lines where a reply's quote of the earlier email starts.
const QUOTE_HEADER = /^(From|De|Von|Da|发件人|寄件者)\s*[:：]/i;
const QUOTE_HEADER_NEXT = /^(Sent|Date|To|Subject|Envoyé|Gesendet|Enviado|Inviato|发送时间|发件时间|收件人|寄件日期)\s*[:：]/i;

function startsQuote(lines, index) {
    const line = lines[index].trim();
    const next = (lines[index + 1] || '').trim();

    return (
        // "On Sun, 13 Dec 2026, Name <a@b.c> wrote:", sometimes wrapped over two lines.
        /^On\s.+wrote:$/i.test(line) ||
        (/^On\s/i.test(line) && /wrote:$/i.test(next)) ||
        /^Am\s.+schrieb.*:$/i.test(line) ||
        /^Le\s.+a écrit\s*:$/i.test(line) ||
        /^在.+写道[:：]$/.test(line) ||
        /^-{2,}\s*(Original Message|Ursprüngliche Nachricht|Message d'origine|原始邮件)\s*-{2,}$/i.test(line) ||
        // Outlook: a "From:" block, sometimes under a line of underscores.
        (/^_{10,}$/.test(line) && QUOTE_HEADER.test(next)) ||
        (QUOTE_HEADER.test(line) && lines.slice(index + 1, index + 5).some((after) => QUOTE_HEADER_NEXT.test(after.trim())))
    );
}

/**
 * Splits a reply into what the supplier wrote and the earlier emails it
 * quotes below, so the quote can be folded away like mail apps do.
 */
export function splitQuoted(body = '') {
    const lines = body.split('\n');

    for (let index = 1; index < lines.length; index += 1) {
        if (startsQuote(lines, index)) {
            const main = lines.slice(0, index).join('\n').trimEnd();
            if (main.trim()) {
                return { main, quoted: lines.slice(index).join('\n').trim() };
            }
        }
    }

    // Only "> " lines at the end.
    let end = lines.length;
    while (end > 0 && (lines[end - 1].startsWith('>') || !lines[end - 1].trim())) {
        end -= 1;
    }
    if (end > 0 && lines.slice(end).some((line) => line.startsWith('>'))) {
        return { main: lines.slice(0, end).join('\n').trimEnd(), quoted: lines.slice(end).join('\n').trim() };
    }

    return { main: body.trim(), quoted: '' };
}

/** The row at the top of each pane. */
export function PaneHeader({ children, className }) {
    return (
        <div className={cn('flex h-14 shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-4', className)}>
            {children}
        </div>
    );
}

/** The "All | Unread" switch from mail apps. `tabs` is [{ value, label }]. */
export function SegmentedTabs({ tabs, value, onChange }) {
    return (
        <div className="inline-flex shrink-0 rounded-lg bg-slate-100 p-1">
            {tabs.map((tab) => (
                <button
                    key={tab.value}
                    type="button"
                    onClick={() => onChange(tab.value)}
                    className={cn(
                        'rounded-md px-3 py-1 text-xs font-medium transition-colors',
                        value === tab.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700',
                    )}
                >
                    {tab.label}
                </button>
            ))}
        </div>
    );
}

/**
 * A folder switch in the list header ("Suppliers 3", "Sent 5"). `highlight`
 * makes the count stand out, as for unread replies. Without a count, no badge.
 */
export function FolderTab({ label, count, active, onClick, highlight = false }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={active}
            className={cn(
                'inline-flex items-center gap-1.5 text-lg font-bold transition-colors',
                active ? 'text-slate-900' : 'text-slate-400 hover:text-slate-600',
            )}
        >
            {label}
            {count != null && (
                <span
                    className={cn(
                        'rounded-full px-1.5 py-0.5 text-[11px] font-semibold tabular-nums',
                        highlight ? 'bg-blue-600 text-white' : active ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-500',
                    )}
                >
                    {count}
                </span>
            )}
        </button>
    );
}

/** The search box and tabs above a card list. */
export function ListToolbar({ search, onSearch, tabs, tab, onTab, placeholder = 'Search' }) {
    return (
        <div className="flex items-center gap-2 p-3">
            <SearchInput
                value={search}
                onChange={(event) => onSearch(event.target.value)}
                placeholder={placeholder}
                aria-label={placeholder}
                className="min-w-0 flex-1 sm:w-auto"
            />
            <SegmentedTabs tabs={tabs} value={tab} onChange={onTab} />
        </div>
    );
}

/** A small label on a list card. tone: dark, outline or red. */
export function Tag({ tone = 'outline', children }) {
    const tones = {
        dark: 'border-transparent bg-slate-900 text-white',
        outline: 'border-slate-200 bg-white text-slate-700',
        red: 'border-red-200 bg-red-50 text-red-700',
        blue: 'border-blue-200 bg-blue-50 text-blue-700',
    };

    return (
        <span className={cn('inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium', tones[tone])}>
            {children}
        </span>
    );
}

/** The centred placeholder shown when nothing is selected. */
export function EmptyPane({ icon: Icon, title, description }) {
    return (
        <div className="flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center">
            <Icon className="h-8 w-8 text-slate-300" />
            <p className="text-sm font-medium text-slate-500">{title}</p>
            {description && <p className="max-w-xs text-xs text-slate-400">{description}</p>}
        </div>
    );
}

/** The scrolling card list in the middle pane. */
export function CardList({ children, empty }) {
    return (
        <div className="min-h-0 flex-1 overflow-y-auto px-3 pb-3">
            {empty ? <p className="px-2 py-10 text-center text-sm text-slate-500">{empty}</p> : <div className="space-y-2">{children}</div>}
        </div>
    );
}
