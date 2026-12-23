import { ClipboardList, Hourglass, Save, Undo2 } from 'lucide-react';

import CreatableSelect from '@/components/creatable-select';
import { MAX_DEADLINE_DAYS, STAGES, STANDARD_DAYS, daysLabel, deadlinesOf, orderLabel } from '@/components/deadline/deadlineOptions';
import { StagePill } from '@/components/ieTechnical/ieTechnicalOptions';
import { FIELD_INPUT_CLASS, FormActions, FormField, FormSection, PrimaryButton } from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * Add/edit form for an order's deadlines. `form` is { order_id, ie_days,
 * cad_days }; blank days are the standard days (`standard`). On the add page
 * `orderOptions` lists the orders to pick from (those with the standard
 * days) and `order` is the one picked (null until then); on the edit page
 * `order` is fixed and shown. Pass `onDiscard` (edit page) for a Discard
 * Changes button; Save and Discard stay disabled until `isDirty`.
 */
export default function DeadlineForm({
    form,
    order = null,
    orderOptions = null,
    standard = STANDARD_DAYS,
    errors = {},
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
    submitLabel = 'Save',
    submittingLabel = 'Saving...',
    note,
}) {
    // The deadlines as they would be with the days entered.
    const preview = order ? deadlinesOf({ ...order, ie_days: form.ie_days, cad_days: form.cad_days }, standard) : null;

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection icon={ClipboardList} title="Order" description="The order whose deadlines these are." className="space-y-6">
                {orderOptions ? (
                    <FormField
                        label="Order"
                        htmlFor="deadline-order"
                        required
                        error={errors.order_id?.[0]}
                        hint="Orders that have the standard days. One with its own deadline is edited from the list."
                        className="max-w-3xl"
                    >
                        <CreatableSelect
                            id="deadline-order"
                            value={form.order_id}
                            options={orderOptions.map((option) => ({ id: option.id, name: orderLabel(option) }))}
                            onChange={(value) => onChange('order_id', value)}
                            placeholder="Select an order"
                            searchPlaceholder="Search style, item or customer"
                            emptyText="No order matches."
                            noun="order"
                            invalid={Boolean(errors.order_id)}
                            disabled={isSubmitting}
                        />
                    </FormField>
                ) : (
                    order && (
                        <FormField label="Order" className="max-w-3xl">
                            <div className="flex h-10 items-center rounded-xl border border-blue-100 bg-blue-50/60 px-3 text-sm font-medium text-slate-700">
                                {orderLabel(order)}
                            </div>
                        </FormField>
                    )
                )}

                {order && (
                    <dl className="grid max-w-3xl grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        <Fact label="Requested from IE">{order.ie_request_date ? formatOrderDate(order.ie_request_date) : '—'}</Fact>
                        <Fact label="Requested from CAD">{order.cad_request_date ? formatOrderDate(order.cad_request_date) : '—'}</Fact>
                    </dl>
                )}
            </FormSection>

            <FormSection
                icon={Hourglass}
                title="Deadlines"
                description="How many days each department has for this order. Leave one blank for the standard days."
                className="grid grid-cols-1 gap-6 md:grid-cols-2"
            >
                {STAGES.map((stage) => (
                    <DaysField
                        key={stage.key}
                        stage={stage}
                        value={form[stage.field]}
                        standardDays={standard[stage.field]}
                        error={errors[stage.field]?.[0]}
                        preview={preview?.[stage.key]}
                        onChange={(value) => onChange(stage.field, value)}
                        disabled={isSubmitting}
                    />
                ))}
            </FormSection>

            <FormActions note={note || 'Enter at least one deadline.'}>
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                {onDiscard && (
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
                    <Save /> {isSubmitting ? submittingLabel : submitLabel}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}

function Fact({ label, children }) {
    return (
        <div>
            <dt className="text-xs text-slate-400">{label}</dt>
            <dd className="mt-0.5 font-medium text-slate-700">{children}</dd>
        </div>
    );
}

/** One department's days, with when the order's deadline would fall. */
function DaysField({ stage, value, standardDays, error, preview, onChange, disabled }) {
    const id = `deadline-${stage.field}`;
    const days = String(value).trim();
    const showPreview = preview && (days === '' || (/^\d+$/.test(days) && Number(days) <= MAX_DEADLINE_DAYS));

    return (
        <FormField
            label={`${stage.title} deadline`}
            htmlFor={id}
            error={error}
            hint={`${stage.description} Whole days, 0 to ${MAX_DEADLINE_DAYS}; blank is the standard ${daysLabel(standardDays)}.`}
        >
            <div className="relative">
                <Input
                    id={id}
                    type="number"
                    min={0}
                    max={MAX_DEADLINE_DAYS}
                    step={1}
                    inputMode="numeric"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    placeholder={`Standard: ${daysLabel(standardDays)}`}
                    aria-invalid={Boolean(error)}
                    className={cn(FIELD_INPUT_CLASS, 'pr-14')}
                    disabled={disabled}
                />
                <span className="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-slate-400">
                    {String(value).trim() === '1' ? 'day' : 'days'}
                </span>
            </div>
            {showPreview && (
                <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    {preview.start ? (
                        <>
                            <StagePill status={preview.status} />
                            <span>Due {formatOrderDate(preview.due)}</span>
                        </>
                    ) : (
                        <span>Starts the day the order is created.</span>
                    )}
                </div>
            )}
        </FormField>
    );
}
