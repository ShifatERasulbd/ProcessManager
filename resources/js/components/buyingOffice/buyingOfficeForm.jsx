import { Save, Store, Undo2, UserRound } from 'lucide-react';

import { FIELD_INPUT_CLASS, FormActions, FormField, FormSection, PrimaryButton } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const TEXTAREA_CLASS =
    'flex min-h-24 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs transition-colors ' +
    'placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 ' +
    'focus-visible:ring-blue-500/20 aria-invalid:border-red-300 aria-invalid:focus-visible:ring-red-500/20 disabled:cursor-not-allowed disabled:opacity-50';

/**
 * Create/edit form for a buying office. `form` is { name, contact_person,
 * contact_designation, email, phone, address }, all strings; only the name
 * is required.
 * Pass `onDiscard` (edit page) to show a Discard Changes button; Save and
 * Discard stay disabled until `isDirty`. `hint` is shown under the name.
 */
export default function BuyingOfficeForm({
    form,
    errors = {},
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
    submitLabel = 'Save',
    submittingLabel = 'Saving...',
    hint,
    note,
}) {
    const errorFor = (name) => errors[name]?.[0];

    const textInput = (name, { type = 'text', placeholder, maxLength = 255, autoFocus = false } = {}) => (
        <Input
            id={`buying-office-${name}`}
            name={name}
            type={type}
            value={form[name]}
            onChange={(event) => onChange(name, event.target.value)}
            placeholder={placeholder}
            maxLength={maxLength}
            aria-invalid={Boolean(errorFor(name))}
            className={FIELD_INPUT_CLASS}
            disabled={isSubmitting}
            autoFocus={autoFocus}
        />
    );

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={Store}
                title="Buying Office Details"
                description="The name shown on orders and in the order form's buying office list, and where the office is."
            >
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <FormField label="Buying Office Name" htmlFor="buying-office-name" required hint={hint} error={errorFor('name')}>
                        {textInput('name', { placeholder: 'e.g. One Tex', maxLength: 100, autoFocus: true })}
                    </FormField>

                    <FormField label="Office Address" htmlFor="buying-office-address" error={errorFor('address')} className="md:col-span-2">
                        <textarea
                            id="buying-office-address"
                            name="address"
                            rows={3}
                            value={form.address}
                            onChange={(event) => onChange('address', event.target.value)}
                            placeholder="House, road, area, city, country"
                            maxLength={1000}
                            aria-invalid={Boolean(errorFor('address'))}
                            className={TEXTAREA_CLASS}
                            disabled={isSubmitting}
                        />
                    </FormField>
                </div>
            </FormSection>

            <FormSection
                icon={UserRound}
                title="Contact Person"
                description="Who to reach at this buying office about its orders. All optional."
            >
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
                    <FormField label="Name" htmlFor="buying-office-contact_person" error={errorFor('contact_person')}>
                        {textInput('contact_person', { placeholder: 'e.g. Rahim Uddin' })}
                    </FormField>

                    <FormField label="Designation" htmlFor="buying-office-contact_designation" error={errorFor('contact_designation')}>
                        {textInput('contact_designation', { placeholder: 'e.g. Merchandising Manager' })}
                    </FormField>

                    <FormField label="Email" htmlFor="buying-office-email" error={errorFor('email')}>
                        {textInput('email', { type: 'email', placeholder: 'e.g. rahim@onetex.com' })}
                    </FormField>

                    <FormField label="Phone" htmlFor="buying-office-phone" error={errorFor('phone')}>
                        {textInput('phone', { type: 'tel', placeholder: 'e.g. +880 1711-000000', maxLength: 50 })}
                    </FormField>
                </div>
            </FormSection>

            <FormActions
                note={
                    note || (
                        <>
                            <span className="text-red-500">*</span> Required fields
                        </>
                    )
                }
            >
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
