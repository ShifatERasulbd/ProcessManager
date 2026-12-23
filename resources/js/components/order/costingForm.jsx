import { Calculator, Plus, Save, Trash2, Undo2 } from 'lucide-react';

import { costingTotal } from '@/components/order/costingOptions';
import { formatPrice } from '@/components/order/sourcingOptions';
import { FIELD_INPUT_CLASS, FormActions, FormField, FormSection, PrimaryButton } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** A dollar amount: a number input with a "$" in front. */
function AmountInput({ id, value, onChange, invalid, disabled, placeholder = '0.00' }) {
    return (
        <div className="relative">
            <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-400">$</span>
            <Input
                id={id}
                type="number"
                min={0}
                step="0.0001"
                inputMode="decimal"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={placeholder}
                aria-invalid={invalid}
                className={cn(FIELD_INPUT_CLASS, 'pl-7')}
                disabled={disabled}
            />
        </div>
    );
}

/**
 * The order's costing: the freight and duty costs, and other costs as rows
 * the merchandiser adds (each a name and an amount), all in US dollars, with
 * their total. The page owns the state: onChange(field, value) sets the
 * freight or duty cost; onOtherCostChange(index, field, value),
 * onAddOtherCost() and onRemoveOtherCost(index) change the rows. Save and
 * Discard stay disabled until `isDirty`.
 */
export default function CostingForm({
    form,
    errors = {},
    onChange,
    onOtherCostChange,
    onAddOtherCost,
    onRemoveOtherCost,
    onSubmit,
    onDiscard,
    onCancel,
    isDirty = false,
    isSubmitting = false,
}) {
    const errorFor = (name) => errors[name]?.[0];
    const total = costingTotal(form);

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={Calculator}
                title="Costing"
                description="The freight, duty and any other costs of this order, in US dollars. Add a row for each other cost."
            >
                <div className="space-y-6">
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField label="Freight Cost" htmlFor="costing-freight_cost" error={errorFor('freight_cost')} hint="In US dollars.">
                            <AmountInput
                                id="costing-freight_cost"
                                value={form.freight_cost}
                                onChange={(value) => onChange('freight_cost', value)}
                                invalid={Boolean(errorFor('freight_cost'))}
                                disabled={isSubmitting}
                            />
                        </FormField>

                        <FormField label="Duty Cost" htmlFor="costing-duty_cost" error={errorFor('duty_cost')} hint="In US dollars.">
                            <AmountInput
                                id="costing-duty_cost"
                                value={form.duty_cost}
                                onChange={(value) => onChange('duty_cost', value)}
                                invalid={Boolean(errorFor('duty_cost'))}
                                disabled={isSubmitting}
                            />
                        </FormField>
                    </div>

                    <div>
                        <div className="mb-3 flex items-center justify-between gap-3">
                            <div>
                                <p className="text-[13px] font-medium text-slate-700">Other Costs</p>
                                <p className="text-xs text-slate-400">Such as testing, inspection or packing: a name and its amount.</p>
                            </div>
                            <Button type="button" variant="outline" size="sm" className="h-9 rounded-xl" onClick={onAddOtherCost} disabled={isSubmitting}>
                                <Plus /> Add Cost
                            </Button>
                        </div>

                        {form.other_costs.length === 0 ? (
                            <p className="rounded-xl border border-dashed border-slate-200 px-4 py-5 text-center text-sm text-slate-400">
                                No other costs. Use Add Cost to list one.
                            </p>
                        ) : (
                            <div className="space-y-3">
                                {form.other_costs.map((cost, index) => {
                                    const labelError = errorFor(`other_costs.${index}.label`);
                                    const amountError = errorFor(`other_costs.${index}.amount`);

                                    return (
                                        <div key={cost.key} className="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                                            <div className="min-w-0">
                                                <Input
                                                    aria-label={`Name of cost ${index + 1}`}
                                                    value={cost.label}
                                                    onChange={(event) => onOtherCostChange(index, 'label', event.target.value)}
                                                    placeholder="e.g. Testing"
                                                    maxLength={100}
                                                    aria-invalid={Boolean(labelError)}
                                                    className={FIELD_INPUT_CLASS}
                                                    disabled={isSubmitting}
                                                />
                                                {labelError && <p className="mt-1.5 text-xs text-red-500">{labelError}</p>}
                                            </div>
                                            <div className="col-start-1 min-w-0 sm:col-start-auto">
                                                <AmountInput
                                                    id={`costing-other-${cost.key}`}
                                                    value={cost.amount}
                                                    onChange={(value) => onOtherCostChange(index, 'amount', value)}
                                                    invalid={Boolean(amountError)}
                                                    disabled={isSubmitting}
                                                />
                                                {amountError && <p className="mt-1.5 text-xs text-red-500">{amountError}</p>}
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="row-start-1 h-10 w-10 shrink-0 rounded-xl text-slate-400 hover:bg-red-50 hover:text-red-600 sm:row-start-auto"
                                                onClick={() => onRemoveOtherCost(index)}
                                                disabled={isSubmitting}
                                                aria-label={`Remove cost ${index + 1}`}
                                                title="Remove"
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    <div className="flex items-center justify-between rounded-2xl border border-blue-100 bg-blue-50/60 px-4 py-3">
                        <span className="text-sm font-medium text-slate-600">Total Cost</span>
                        <span className="text-base font-semibold text-slate-900">{total === null ? '—' : formatPrice(total)}</span>
                    </div>
                </div>
            </FormSection>

            <FormActions note="Leave a cost blank if there is none.">
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onDiscard} disabled={isSubmitting || !isDirty}>
                    <Undo2 /> Discard Changes
                </Button>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    <Save /> {isSubmitting ? 'Saving...' : 'Save Costing'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
