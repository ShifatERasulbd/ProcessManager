import { ClipboardList, ExternalLink, FileText, History, Paperclip } from 'lucide-react';
import { Link } from 'react-router-dom';

import { Panel, StatusPill } from '@/components/layout/page';
import { formatTimestamp } from '@/components/order/detailsDocument';
import { formatFileSize, formatOrderDate } from '@/components/order/orderOptions';
import { useAppContext } from '@/context/AppContext';

/**
 * Beside a department's form (IE Technical, CAD): the order as the
 * merchandiser entered it (`details`), the page's own panels (`children`),
 * the order's files, and what was saved on the page's record for the order
 * before (`history`, newest first; leave it out to show no Previous Data), as
 * the page's API returns them.
 * `fields` says how each saved field reads in the history:
 * { field: { label, format(value) } }; a value of null reads as "—".
 * `department` ('ie', 'cad' or 'sample') is the page's: its Status reads
 * Pending until that department's part is saved, then Completed.
 */
// What says a department's part of the order is done: IE authorized it, CAD gave the consumption, the sample was submitted.
const DEPARTMENT_DONE = { ie: 'ie_authorized', cad: 'cad_complete', sample: 'sample_submitted' };

export default function OrderSidePanel({ details, history = null, fields = {}, department, children }) {
    const { can } = useAppContext();

    if (!details) {
        return null;
    }

    const doneField = DEPARTMENT_DONE[department];
    const isCompleted = Boolean(doneField && details[doneField]);

    return (
        <div className="space-y-6">
            <Panel
                icon={ClipboardList}
                title="Order Details"
                description="As the merchandiser entered it."
                actions={
                    details.id &&
                    can('read-orders') && (
                        <Link
                            to={`/order/${details.id}`}
                            target="_blank"
                            className="inline-flex items-center gap-1 text-xs font-medium text-blue-600 hover:underline"
                            title="Open the order in a new tab"
                        >
                            Open <ExternalLink className="h-3.5 w-3.5" />
                        </Link>
                    )
                }
            >
                <dl className="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-slate-100 p-6 text-sm">
                    <Fact label="Buying Office">{details.buying_office}</Fact>
                    <Fact label="Customer">{details.customer}</Fact>
                    <Fact label="Style">{details.style}</Fact>
                    <Fact label="Item Name">{details.item_name}</Fact>
                    <Fact label="Qty / MOQ">{Number(details.order_qty).toLocaleString()}</Fact>
                    <Fact label="Dev Sample">{details.dev_sample_qty ? `${Number(details.dev_sample_qty).toLocaleString()} pcs` : '—'}</Fact>
                    {doneField && (
                        <Fact label="Status">
                            <StatusPill tone={isCompleted ? 'emerald' : 'amber'} className="normal-case">
                                {isCompleted ? 'Completed' : 'Pending'}
                            </StatusPill>
                        </Fact>
                    )}
                    <Fact label="Inquiry Date">{details.inquiry_date ? formatOrderDate(details.inquiry_date) : '—'}</Fact>
                    <Fact label="Buyer Deadline">
                        {details.costing_requested_date ? formatOrderDate(details.costing_requested_date) : '—'}
                    </Fact>
                    <Fact label="Item Received" wide>
                        {details.item_received.length > 0 ? (
                            <span className="flex flex-wrap gap-1.5">
                                {details.item_received.map((item) => (
                                    <StatusPill key={item} tone="slate" className="normal-case">
                                        {item}
                                    </StatusPill>
                                ))}
                            </span>
                        ) : (
                            '—'
                        )}
                    </Fact>
                    <Fact label="Color">{details.color || '—'}</Fact>
                    <Fact label="Size">{details.size || '—'}</Fact>
                    <Fact label="Composition" wide>
                        <span className="break-words whitespace-pre-line">{details.composition || 'Not entered'}</span>
                    </Fact>
                    <Fact label="Created" wide>
                        {formatTimestamp(details.created_at)}
                        {details.creator && <span className="font-normal text-slate-500"> by {details.creator}</span>}
                    </Fact>
                </dl>
            </Panel>

            {children}

            <Panel icon={Paperclip} title="Files" description="What the buyer sent with the order.">
                <div className="border-t border-slate-100 p-6">
                    <Files files={details.attachments} />
                </div>
            </Panel>

            {history && (
                <Panel icon={History} title="Previous Data" description="What was saved for this order before, newest first.">
                    <div className="border-t border-slate-100 p-6">
                        <HistoryList history={history} fields={fields} />
                    </div>
                </Panel>
            )}
        </div>
    );
}

/** One label and value of a side panel; `wide` spans both columns. */
export function Fact({ label, wide = false, children }) {
    return (
        <div className={wide ? 'col-span-2 min-w-0' : 'min-w-0'}>
            <dt className="text-xs text-slate-400">{label}</dt>
            <dd className="mt-0.5 font-medium text-slate-800">{children || '—'}</dd>
        </div>
    );
}

function Files({ files }) {
    if (files.length === 0) {
        return <p className="text-sm text-slate-500">No files.</p>;
    }

    const images = files.filter((file) => file.is_image);
    const documents = files.filter((file) => !file.is_image);

    return (
        <div className="space-y-3">
            {images.length > 0 && (
                <div className="grid grid-cols-2 gap-3">
                    {images.map((file) => (
                        <a
                            key={file.id}
                            href={file.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="group block overflow-hidden rounded-xl border border-slate-200"
                            title={`${file.original_name} (${file.type})`}
                        >
                            <img src={file.url} alt={file.original_name} className="h-24 w-full bg-slate-50 object-cover" loading="lazy" />
                            <span className="block truncate px-2 py-1 text-xs text-slate-600 group-hover:text-blue-600">{file.original_name}</span>
                        </a>
                    ))}
                </div>
            )}
            {documents.map((file) => (
                <a
                    key={file.id}
                    href={file.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 hover:border-blue-200 hover:bg-blue-50/40"
                >
                    <FileText className="h-5 w-5 shrink-0 text-blue-600" />
                    <span className="min-w-0">
                        <span className="block truncate text-sm font-medium text-slate-800">{file.original_name}</span>
                        <span className="block text-xs text-slate-400">
                            {file.type} · {formatFileSize(file.size)}
                        </span>
                    </span>
                </a>
            ))}
        </div>
    );
}

function HistoryList({ history, fields }) {
    if (history.length === 0) {
        return <p className="text-sm text-slate-500">Nothing saved yet.</p>;
    }

    return (
        <ol className="space-y-4">
            {history.map((entry, index) => (
                <li key={`${entry.at}-${index}`} className="relative border-l-2 border-blue-100 pl-4">
                    <span className="absolute top-1 -left-[5px] h-2 w-2 rounded-full bg-blue-500" />
                    <p className="text-xs text-slate-500">
                        {formatTimestamp(entry.at)}
                        {entry.by ? ` · ${entry.by}` : ''}
                    </p>
                    <ul className="mt-1 space-y-0.5 text-sm">
                        {entry.changes.map((change) => {
                            const field = fields[change.field] ?? { label: change.field, format: String };
                            const shown = (value) => (value === null || value === undefined || value === '' ? '—' : field.format(value));

                            return (
                                <li key={change.field} className="text-slate-700">
                                    <span className="text-slate-500">{field.label}:</span>{' '}
                                    {entry.event === 'created' || change.old === null || change.old === undefined ? (
                                        <span className="font-medium">{shown(change.new)}</span>
                                    ) : (
                                        <>
                                            <span className="text-slate-400 line-through">{shown(change.old)}</span>{' '}
                                            <span className="text-slate-400">→</span> <span className="font-medium">{shown(change.new)}</span>
                                        </>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </li>
            ))}
        </ol>
    );
}
