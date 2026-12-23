import { CalendarClock, ClipboardList, Save, Send, Undo2 } from 'lucide-react';

import CreatableSelect from '@/components/creatable-select';
import { StagePill, addDays, stageStatus, todayIso } from '@/components/ieTechnical/ieTechnicalOptions';
import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    PrimaryButton,
    ReadOnlyValue,
    StatusPill,
} from '@/components/layout/page';
import StageCard from '@/components/layout/stageCard';
import { formatOrderDate, orderLabel } from '@/components/order/orderOptions';
import { DEFAULT_SAMPLE_DEADLINE_DAYS } from '@/components/sample/sampleOptions';
import { formatAddedOn } from '@/components/supplier/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const GRID = 'grid grid-cols-1 gap-6 md:grid-cols-2 2xl:grid-cols-3';

/**
 * Create/edit form for a sample entry. The page owns the state: onChange(name,
 * value) updates one field. `orders` are the orders it may be tagged to (those
 * without an entry, plus its own).
 * mode "edit": pass the saved `sample` and `onDiscard`; Update and Discard stay
 * disabled until `isDirty`.
 * What is set rather than entered is shown in a card: on a new entry that
 * includes the dev sample requirement the merchandiser gave on the order (an
 * order without one, and the edit form, keep the field to enter it).
 */
export default function SampleForm({
    mode = 'create',
    sample = null,
    form,
    errors = {},
    orders = [],
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
}) {
    const isCreate = mode === 'create';
    const errorFor = (name) => errors[name]?.[0];
    const orderOptions = orders.map((order) => ({ id: order.id, name: orderLabel(order) }));
    const order = orders.find((option) => String(option.id) === String(form.order_id));

    // Set, not entered: requested the day the order was created (side by side
    // with IE and CAD), submitted the day the entry is first saved.
    const requested = order?.sample_requested_date || null;
    const days = Number(order?.sample_deadline_days ?? DEFAULT_SAMPLE_DEADLINE_DAYS);
    // The day the sample was submitted, as entered (today unless changed): today or later, or the day it already has.
    const submitted = form.submission_date || null;
    const today = todayIso();
    const savedSubmission = sample?.submission_date || null;
    const earliestSubmission = savedSubmission && savedSubmission < today ? savedSubmission : today;
    // A new entry takes the pieces the merchandiser asked for on the order (the page fills them in).
    const qtyFromOrder = isCreate && (!order || Boolean(order.dev_sample_qty));
    const stageItems = [
        { label: 'Dev Sample Required', value: 'Yes' },
        ...(qtyFromOrder
            ? [
                  {
                      label: 'Dev Sample Requirement (Pcs)',
                      value: order ? `${Number(order.dev_sample_qty).toLocaleString()} pcs` : 'Pick the order',
                      hint: order ? 'Set by the merchandiser' : undefined,
                  },
              ]
            : []),
        { label: 'Requested Date', value: !order ? 'Pick the order' : requested ? formatOrderDate(requested) : '—' },
        {
            label: 'Deadline for Sample',
            value: `${days} day${days === 1 ? '' : 's'}`,
            hint: requested ? `Due ${formatOrderDate(addDays(requested, days))}` : undefined,
        },
        {
            label: 'Delay or Advance',
            value: requested ? <StagePill status={stageStatus(requested, submitted, days)} /> : '—',
            hint: `Against the ${days}-day deadline`,
        },
    ];

    const input = (name, { type = 'text', placeholder, maxLength, disabled = false, ...rest } = {}) => (
        <Input
            id={`sample-${name}`}
            name={name}
            type={type}
            value={form[name] ?? ''}
            onChange={(event) => onChange(name, event.target.value)}
            placeholder={placeholder}
            maxLength={maxLength}
            aria-invalid={Boolean(errorFor(name))}
            className={FIELD_INPUT_CLASS}
            disabled={isSubmitting || disabled}
            {...rest}
        />
    );

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={ClipboardList}
                title="Order"
                description="The order this sample entry is tagged to. Each order has one sample entry at most. Its details are beside the form."
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                <div>
                    {isCreate ? (
                        <FormField
                            label="Order"
                            htmlFor="sample-order_id"
                            required
                            error={errorFor('order_id')}
                            hint="Search by customer, style, item or buying office. Orders that already have a sample entry are not listed."
                            className="max-w-xl"
                        >
                            <CreatableSelect
                                id="sample-order_id"
                                value={form.order_id}
                                options={orderOptions}
                                onChange={(id) => onChange('order_id', id)}
                                placeholder="Select order"
                                searchPlaceholder="Search customer, style, item..."
                                emptyText="Every order already has a sample entry."
                                noun="order"
                                invalid={Boolean(errorFor('order_id'))}
                                disabled={isSubmitting}
                            />
                        </FormField>
                    ) : (
                        <FormField label="Order" hint="A submitted sample stays on its order." className="max-w-xl">
                            <ReadOnlyValue>{order ? orderLabel(order) : '—'}</ReadOnlyValue>
                        </FormField>
                    )}

                    {!isCreate && sample && (
                        <p className="mt-4 text-xs text-slate-500">
                            Submitted {formatAddedOn(sample.created_at)}
                            {sample.creator?.name && ` by ${sample.creator.name}`} · Last saved {formatAddedOn(sample.updated_at)}
                            {sample.editor?.name && ` by ${sample.editor.name}`}
                        </p>
                    )}
                </div>
            </FormSection>

            <FormSection
                icon={CalendarClock}
                title="Dev Sample & Submission"
                description="Every order gets a dev sample. Enter the day it was submitted: today unless you change it. No need to wait for IE or CAD."
                className={GRID}
            >
                <StageCard items={stageItems} className="md:col-span-2 2xl:col-span-3" />
                {qtyFromOrder && errorFor('dev_sample_qty') && (
                    <p className="-mt-4 text-xs text-red-500 md:col-span-2 2xl:col-span-3">{errorFor('dev_sample_qty')}</p>
                )}

                {!qtyFromOrder && (
                    <FormField
                        label="Dev Sample Requirement (Pcs)"
                        htmlFor="sample-dev_sample_qty"
                        required
                        error={errorFor('dev_sample_qty')}
                        hint={[
                            order?.dev_sample_qty ? `The merchandiser asked for ${Number(order.dev_sample_qty).toLocaleString()} pcs.` : null,
                            isCreate
                                ? 'Submitting emails the merchandiser who created the order; after that only they or a super admin can change it.'
                                : 'How many pieces the dev sample needs.',
                        ]
                            .filter(Boolean)
                            .join(' ')}
                    >
                        {input('dev_sample_qty', {
                            type: 'number',
                            placeholder: 'e.g. 15',
                            min: 1,
                            step: 1,
                            inputMode: 'numeric',
                        })}
                    </FormField>
                )}

                <FormField
                    label="Sample Submission Date"
                    htmlFor="sample-submission_date"
                    required
                    error={errorFor('submission_date')}
                    hint="The day the sample was submitted: today or later."
                >
                    {input('submission_date', { type: 'date', min: earliestSubmission })}
                </FormField>
            </FormSection>

            <FormActions
                note={
                    <>
                        <span className="text-red-500">*</span> Required fields
                    </>
                }
            >
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                {!isCreate && onDiscard && (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-10 rounded-xl"
                        onClick={onDiscard}
                        disabled={isSubmitting || !isDirty}
                    >
                        <Undo2 /> Discard Changes
                    </Button>
                )}
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    {isCreate ? (
                        <>
                            <Send /> {isSubmitting ? 'Submitting...' : 'Submit Sample'}
                        </>
                    ) : (
                        <>
                            <Save /> {isSubmitting ? 'Updating...' : 'Update Entry'}
                        </>
                    )}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
