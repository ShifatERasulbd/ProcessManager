import { BadgeCheck, CalendarDays, ClipboardList, DraftingCompass, Factory, FileSpreadsheet, FileText, FlaskConical, Paperclip, Timer } from 'lucide-react';
import { Link } from 'react-router-dom';

import { cadDeadline, cadStatus, formatConsumption } from '@/components/cad/cadOptions';
import { StagePill, addDays, deadlineOf, formatCm, formatSmv, ieStatus, localDate, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';
import { StatusPill } from '@/components/layout/page';
import {
    ITEM_TYPES,
    BuyerDeadlinePill,
    ORDER_STATUSES,
    departmentsWaiting,
    formatFileSize,
    formatOrderDate,
    orderStatus,
} from '@/components/order/orderOptions';
import { costingTotal } from '@/components/order/costingOptions';
import { SOURCING_GROUPS, SOURCING_PRICES, formatPrice, sourcingFilled } from '@/components/order/sourcingOptions';
import { devSampleLabel, sampleStage } from '@/components/sample/sampleOptions';
import { useAppContext } from '@/context/AppContext';
import { cn } from '@/lib/utils';

/** "2026-12-14T06:31:00Z" → "14 Dec 2026, 12:31" in the user's time zone. */
export function formatTimestamp(value) {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

const plural = (count, noun) => `${count} ${noun}${count === 1 ? '' : 's'}`;

/**
 * Everything about one order, laid out as a document: the details page shows
 * it, and printing it ("Save as PDF") gives the PDF. Emails with suppliers
 * are left out (they are on the Email page). `details` is what
 * /api/orders/{id}/details returns.
 */
export default function OrderDetailsDocument({ details }) {
    const { order, approved } = details;
    const status = ORDER_STATUSES[orderStatus(order)];

    return (
        <article
            data-print-document
            className="mx-auto max-w-5xl rounded-2xl border border-slate-200/80 bg-white p-6 shadow-[0_8px_30px_rgba(15,23,42,0.06)] md:p-10 print:max-w-none print:rounded-none print:border-0 print:p-0 print:shadow-none"
        >
            <header className="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-6">
                <div className="min-w-0">
                    <p className="text-xs font-semibold tracking-[0.2em] text-blue-600 uppercase">AVANT · Order Details</p>
                    <h2 className="mt-2 text-3xl font-bold tracking-tight text-slate-900">{order.customer?.name}</h2>
                    <p className="mt-1 text-slate-600">
                        Style {order.style} · {order.item_name} · {order.buying_office?.name}
                    </p>
                </div>
                <div className="space-y-1.5 text-right">
                    <StatusPill tone={status.tone} className="normal-case">
                        {status.label}
                    </StatusPill>
                    <p className="text-xs text-slate-500">Order #{order.id}</p>
                    <p className="text-xs text-slate-500">Generated {formatTimestamp(new Date())}</p>
                </div>
            </header>

            <Section icon={ClipboardList} title="Order">
                <Facts>
                    <Fact label="Buying Office">{order.buying_office?.name}</Fact>
                    <Fact label="Customer">{order.customer?.name}</Fact>
                    <Fact label="Style">{order.style}</Fact>
                    <Fact label="Item Name">{order.item_name}</Fact>
                    <Fact label="Qty / MOQ">{Number(order.order_qty).toLocaleString()}</Fact>
                    <Fact label="Dev Sample Requirement">
                        {order.dev_sample_qty ? `${Number(order.dev_sample_qty).toLocaleString()} pcs` : <Muted>Not entered</Muted>}
                    </Fact>
                    <Fact label="Color">{order.color || <Muted>Not entered</Muted>}</Fact>
                    <Fact label="Size">{order.size || <Muted>Not entered</Muted>}</Fact>
                    <Fact label="Inquiry Date">{formatOrderDate(order.inquiry_date)}</Fact>
                    <Fact label="Item Received">
                        <span className="flex flex-wrap gap-1.5">
                            {(order.item_received || []).map((item) => (
                                <StatusPill key={item} tone="slate" className="normal-case">
                                    {item}
                                </StatusPill>
                            ))}
                        </span>
                    </Fact>
                    <Fact label="Created">
                        {formatTimestamp(order.created_at)}
                        {order.creator?.name && <span className="block text-xs font-normal text-slate-500">by {order.creator.name}</span>}
                    </Fact>
                    <Fact label="Last Updated">{formatTimestamp(order.updated_at)}</Fact>
                </Facts>
                <dl className="mt-5 break-inside-avoid">
                    <dt className="text-xs font-medium tracking-wide text-slate-500 uppercase">Composition</dt>
                    <dd className="mt-1 text-sm font-medium break-words whitespace-pre-line text-slate-900">
                        {order.composition || <Muted>Not entered</Muted>}
                    </dd>
                </dl>
            </Section>

            <CostingSection order={order} />

            <SourcingSection order={order} />

            {details.can_read_ie_technical && <IeTechnicalSection record={details.ie_technical} defaultDays={details.ie_default_deadline_days} />}

            {details.can_read_cad && (
                <CadSection
                    entry={details.cad_entry}
                    orderId={order.id}
                    requestedOn={details.cad_requested_on}
                    deadlineDays={details.cad_deadline_days}
                />
            )}

            {details.can_read_samples && (
                <SampleSection
                    sample={details.sample}
                    orderId={order.id}
                    requestedOn={details.sample_requested_on}
                    deadlineDays={details.sample_deadline_days}
                />
            )}

            <ApprovalSection order={order} approved={approved} />

            <Section icon={Paperclip} title="Files from the Buyer">
                <BuyerFiles files={order.attachments || []} />
            </Section>

        </article>
    );
}

function Section({ icon: Icon, title, children }) {
    return (
        <section className="mt-8">
            <h3 className="mb-4 flex items-center gap-2 border-b border-slate-100 pb-2 text-base font-semibold text-slate-900 break-after-avoid">
                {Icon && <Icon className="h-4 w-4 text-blue-600" />}
                {title}
            </h3>
            {children}
        </section>
    );
}

function Facts({ children }) {
    return <dl className="grid grid-cols-2 gap-x-8 gap-y-5 md:grid-cols-3 print:grid-cols-3">{children}</dl>;
}

function Fact({ label, children }) {
    return (
        <div className="min-w-0 break-inside-avoid">
            <dt className="text-xs font-medium tracking-wide text-slate-500 uppercase">{label}</dt>
            <dd className="mt-1 text-sm font-medium break-words text-slate-900">{children ?? '—'}</dd>
        </div>
    );
}

function Muted({ children }) {
    return <span className="font-normal text-slate-400">{children}</span>;
}

/**
 * The buyer deadline, and the freight, duty and other costs the merchandiser
 * filled in with their total, with a link to fill them in (left out of the PDF).
 */
function CostingSection({ order }) {
    const { can } = useAppContext();
    const otherCosts = order.other_costs ?? [];
    const total = costingTotal(order);

    return (
        <Section icon={CalendarDays} title="Costing">
            <Facts>
                <Fact label="Buyer Deadline">
                    {order.costing_requested_date ? formatOrderDate(order.costing_requested_date) : <Muted>Not given</Muted>}
                </Fact>
                <Fact label="Deadline Status">
                    <BuyerDeadlinePill order={order} />
                </Fact>
                <Fact label="Freight Cost">{formatPrice(order.freight_cost) || <Muted>Not entered</Muted>}</Fact>
                <Fact label="Duty Cost">{formatPrice(order.duty_cost) || <Muted>Not entered</Muted>}</Fact>
                {otherCosts.map((cost, index) => (
                    <Fact key={`${cost.label}-${index}`} label={cost.label}>
                        {formatPrice(cost.amount)}
                    </Fact>
                ))}
                <Fact label="Total Cost">{total === null ? <Muted>—</Muted> : formatPrice(total)}</Fact>
            </Facts>
            {can('update-orders') && (
                <Link to={`/order/${order.id}/costing`} className="mt-4 inline-block text-sm font-medium text-blue-600 hover:underline print:hidden">
                    {total === null ? 'Fill in costing' : 'Edit costing'}
                </Link>
            )}
        </Section>
    );
}

/**
 * The fabric mill, down and zipper suppliers, their prices and the submitted
 * FOB price the merchandiser filled in, with a link to fill them in (left
 * out of the PDF).
 */
function SourcingSection({ order }) {
    const { can } = useAppContext();
    const filled = sourcingFilled(order);

    return (
        <Section icon={Factory} title="Sourcing">
            {/* A column per group, as on the costing sheet: the name over its price. */}
            <div className="grid grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-3 print:grid-cols-3">
                {SOURCING_GROUPS.map((group) => (
                    <dl key={group.key} className="space-y-5">
                        <Fact label={group.nameLabel}>{order[group.relation]?.name || <Muted>Not entered</Muted>}</Fact>
                        <Fact label={group.priceLabel}>{formatPrice(order[group.priceField]) || <Muted>Not entered</Muted>}</Fact>
                    </dl>
                ))}
                {SOURCING_PRICES.map((price) => (
                    <dl key={price.key}>
                        <Fact label={price.priceLabel}>{formatPrice(order[price.priceField]) || <Muted>Not entered</Muted>}</Fact>
                    </dl>
                ))}
            </div>
            {can('update-orders') && (
                <Link to={`/order/${order.id}/sourcing`} className="mt-4 inline-block text-sm font-medium text-blue-600 hover:underline print:hidden">
                    {filled === 0 ? 'Fill in sourcing' : 'Edit sourcing'}
                </Link>
            )}
        </Section>
    );
}

function IeTechnicalSection({ record, defaultDays }) {
    if (!record) {
        return (
            <Section icon={Timer} title="IE Technical">
                <p className="text-sm text-slate-500">Not started yet.</p>
            </Section>
        );
    }

    const deadline = deadlineOf(record, defaultDays);

    return (
        <Section icon={Timer} title="IE Technical">
            <Facts>
                <Fact label="Request to IE (SMV & CM)">{formatOrderDate(record.ie_request_date)}</Fact>
                <Fact label="Deadline">{plural(deadline, 'day')}</Fact>
                <Fact label="Receive From IE (SMV & CM)">
                    {record.ie_receive_date ? formatOrderDate(record.ie_receive_date) : <Muted>Pending</Muted>}
                </Fact>
                <Fact label="Delay or Advance">
                    <StagePill status={ieStatus(record, defaultDays)} />
                </Fact>
                <Fact label="SMV">{formatSmv(record.smv)}</Fact>
                <Fact label="CM">{formatCm(record.cm)}</Fact>
                <Fact label="Authorized On">
                    {record.authorized_on ? formatOrderDate(record.authorized_on) : <Muted>Not authorized yet</Muted>}
                </Fact>
                <Fact label="Authorized By">{record.authorizer?.name || <Muted>—</Muted>}</Fact>
                <Fact label="Signature">
                    {record.signature_url ? (
                        <img
                            src={record.signature_url}
                            alt={`Signature of ${record.authorizer?.name || 'the authorizer'}`}
                            className="h-14 max-w-[200px] object-contain"
                        />
                    ) : (
                        <Muted>Not signed</Muted>
                    )}
                </Fact>
            </Facts>
        </Section>
    );
}

/**
 * The order at CAD: when it was requested (`requestedOn`, the day the order
 * was created, side by side with IE and sample) and received, the delay or
 * advance against CAD's `deadlineDays`, the fabric consumption and CAD's
 * authorization signature, with a link to add or edit the entry (left out of
 * the PDF).
 */
function CadSection({ entry, orderId, requestedOn, deadlineDays }) {
    const { can } = useAppContext();
    const link = entry
        ? can('update-cad') && { to: `/cad/${entry.id}/edit`, label: 'Edit CAD entry' }
        : can('create-cad') && { to: `/cad/add?order=${orderId}`, label: 'Add CAD entry' };
    const deadline = cadDeadline({ cad_requested_on: requestedOn, cad_deadline_days: deadlineDays, cad_entry: entry });

    return (
        <Section icon={DraftingCompass} title="CAD">
            {requestedOn || entry ? (
                <Facts>
                    <Fact label="Request to CAD (Fab Cons)">{requestedOn ? formatOrderDate(requestedOn) : <Muted>—</Muted>}</Fact>
                    <Fact label="Receive From CAD (Fab Cons)">
                        {entry?.completed_at ? formatOrderDate(localDate(entry.completed_at)) : <Muted>Pending</Muted>}
                    </Fact>
                    <Fact label="Delay or Advance">
                        {deadline ? <StagePill status={deadline.status} /> : <Muted>—</Muted>}
                        {deadline && (
                            <span className="block text-xs font-normal text-slate-500">
                                {deadline.days} day{deadline.days === 1 ? '' : 's'} deadline, due {formatOrderDate(deadline.due)}
                            </span>
                        )}
                    </Fact>
                    <Fact label="Fabric Consumption">
                        {cadStatus(entry) === 'complete' ? (
                            formatConsumption(entry.fabric_consumption, entry.fabric_consumption_unit)
                        ) : (
                            <Muted>—</Muted>
                        )}
                    </Fact>
                    {entry && (
                        <Fact label="Last Saved">
                            {formatTimestamp(entry.updated_at)}
                            {entry.editor?.name && <span className="block text-xs font-normal text-slate-500">by {entry.editor.name}</span>}
                        </Fact>
                    )}
                    <Fact label="Authorized On">
                        {entry?.signed_at ? formatOrderDate(localDate(entry.signed_at)) : <Muted>Not authorized yet</Muted>}
                    </Fact>
                    <Fact label="Authorized By">{entry?.signer?.name || <Muted>—</Muted>}</Fact>
                    <Fact label="Signature">
                        {entry?.signature_url ? (
                            <img
                                src={entry.signature_url}
                                alt={`Signature of ${entry.signer?.name || 'the authorizer'}`}
                                className="h-14 max-w-[200px] object-contain"
                            />
                        ) : (
                            <Muted>Not signed</Muted>
                        )}
                    </Fact>
                </Facts>
            ) : (
                <p className="text-sm text-slate-500">No CAD entry yet.</p>
            )}
            {link && (
                <Link to={link.to} className="mt-4 inline-block text-sm font-medium text-blue-600 hover:underline print:hidden">
                    {link.label}
                </Link>
            )}
        </Section>
    );
}

/**
 * The order's sample entry, with a link to add or edit it (left out of the
 * PDF). Before there is one: when the sample was requested (`requestedOn`,
 * the day the order was created) and how its `deadlineDays` stand.
 */
function SampleSection({ sample, orderId, requestedOn, deadlineDays }) {
    const { can } = useAppContext();
    const link = sample
        ? sample.can_edit && { to: `/sample/${sample.id}/edit`, label: 'Edit sample entry' }
        : can('create-samples') && { to: `/sample/add?order=${orderId}`, label: 'Add sample entry' };
    const days = Number(deadlineDays);

    return (
        <Section icon={FlaskConical} title="Sample">
            {sample ? (
                <Facts>
                    <Fact label="Dev Sample Requirement">{devSampleLabel(sample)}</Fact>
                    <Fact label="Submission Requested">
                        {sample.requested_date ? formatOrderDate(sample.requested_date) : <Muted>Not yet</Muted>}
                    </Fact>
                    <Fact label="Submitted">
                        {sample.submission_date ? formatOrderDate(sample.submission_date) : <Muted>Not yet</Muted>}
                    </Fact>
                    <Fact label="Delay or Advance">
                        {sample.requested_date && sample.submission_date ? <StagePill status={sampleStage(sample)} /> : <Muted>—</Muted>}
                    </Fact>
                </Facts>
            ) : requestedOn ? (
                <Facts>
                    <Fact label="Dev Sample Requirement">
                        <Muted>Not given yet</Muted>
                    </Fact>
                    <Fact label="Submission Requested">{formatOrderDate(requestedOn)}</Fact>
                    <Fact label="Submitted">
                        <Muted>Not yet</Muted>
                    </Fact>
                    <Fact label="Delay or Advance">
                        <StagePill status={stageStatus(requestedOn, null, days)} />
                        <span className="block text-xs font-normal text-slate-500">
                            {days} day{days === 1 ? '' : 's'} deadline, due {formatOrderDate(addDays(requestedOn, days))}
                        </span>
                    </Fact>
                </Facts>
            ) : (
                <p className="text-sm text-slate-500">No sample entry yet.</p>
            )}
            {link && (
                <Link to={link.to} className="mt-4 inline-block text-sm font-medium text-blue-600 hover:underline print:hidden">
                    {link.label}
                </Link>
            )}
        </Section>
    );
}

/** The end of the process: a superior approves the order once IE, CAD, the sample and the sourcing are all done. */
function ApprovalSection({ order, approved }) {
    const status = orderStatus(order);

    return (
        <Section icon={BadgeCheck} title="Approval">
            <Facts>
                <Fact label="Status">
                    <StatusPill tone={ORDER_STATUSES[status].tone} className="normal-case">
                        {ORDER_STATUSES[status].label}
                    </StatusPill>
                </Fact>
                {status === 'approved' ? (
                    <>
                        <Fact label="Approved On">{approved?.at ? formatTimestamp(approved.at) : <Muted>—</Muted>}</Fact>
                        <Fact label="Approved By">{approved?.by?.name || <Muted>—</Muted>}</Fact>
                    </>
                ) : (
                    <Fact label="Next">
                        {status === 'pending' ? (
                            'A superior approves it: IE, CAD, the sample and the sourcing are all done.'
                        ) : (
                            <Muted>
                                Comes to a superior once IE, CAD, the sample and the sourcing are all done. Waiting for {departmentsWaiting(order).join(', ')}.
                            </Muted>
                        )}
                    </Fact>
                )}
            </Facts>
        </Section>
    );
}

function BuyerFiles({ files }) {
    if (files.length === 0) {
        return <p className="text-sm text-slate-500">No files.</p>;
    }

    const groups = ITEM_TYPES.map((type) => [type, files.filter((file) => file.type === type)]).filter(([, list]) => list.length > 0);

    return (
        <div className="space-y-5">
            {groups.map(([type, list]) => {
                const images = list.filter((file) => file.is_image);
                const documents = list.filter((file) => !file.is_image);

                return (
                    <div key={type}>
                        <p className="mb-2 text-xs font-medium tracking-wide text-slate-500 uppercase">
                            {type} · {plural(list.length, 'file')}
                        </p>

                        {images.length > 0 && (
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 print:grid-cols-4">
                                {images.map((file) => (
                                    <a
                                        key={file.id}
                                        href={file.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="group block break-inside-avoid overflow-hidden rounded-xl border border-slate-200"
                                    >
                                        <img src={file.url} alt={file.original_name} className="h-32 w-full bg-slate-50 object-cover" />
                                        <span className="block truncate px-2 py-1.5 text-xs text-slate-600 group-hover:text-blue-600">
                                            {file.original_name}
                                        </span>
                                    </a>
                                ))}
                            </div>
                        )}

                        {documents.length > 0 && (
                            <ul className={cn('divide-y divide-slate-100 rounded-xl border border-slate-200', images.length > 0 && 'mt-3')}>
                                {documents.map((file) => {
                                    const FileIcon = /\.xlsx?$/i.test(file.original_name) ? FileSpreadsheet : FileText;

                                    return (
                                        <li key={file.id} className="flex items-center gap-3 px-3 py-2 break-inside-avoid">
                                            <FileIcon className="h-4 w-4 shrink-0 text-slate-500" />
                                            <a
                                                href={file.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="min-w-0 flex-1 truncate text-sm text-slate-800 hover:text-blue-600"
                                            >
                                                {file.original_name}
                                            </a>
                                            <span className="shrink-0 text-xs text-slate-400">{formatFileSize(file.size)}</span>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
