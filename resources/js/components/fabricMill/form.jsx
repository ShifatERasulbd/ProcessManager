import { Factory, Plus, Save, Undo2 } from 'lucide-react';

import { formatAddedOn } from '@/components/supplier/table';
import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    PrimaryButton,
    StatusPill,
} from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const TEXTAREA_CLASS =
    'flex min-h-24 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs transition-colors ' +
    'placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 ' +
    'focus-visible:ring-blue-500/20 aria-invalid:border-red-300 aria-invalid:focus-visible:ring-red-500/20 disabled:cursor-not-allowed disabled:opacity-50';

/**
 * Create/edit form for a fabric mill. `form` is { name, contact_person, email, phone, address }.
 * mode "create": a blank form for a new mill.
 * mode "edit": pass the saved `mill` and `onDiscard`. Who added it and how many
 * orders name it are shown above the fields, and Update and Discard stay
 * disabled until `isDirty`.
 */
export default function FabricMillForm({
    mode = 'create',
    mill = null,
    form,
    errors = {},
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
}) {
    const isCreate = mode === 'create';
    const errorFor = (name) => errors[name]?.[0];
    const usedIn = mill?.orders_count ?? 0;

    const textInput = (name, { type = 'text', placeholder, maxLength = 255, autoFocus = false } = {}) => (
        <Input
            id={`fabric-mill-${name}`}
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
                icon={Factory}
                title={isCreate ? 'New Fabric Mill' : 'Edit Fabric Mill Details'}
                description={
                    isCreate
                        ? 'Only the name is required. Once added, merchandisers can pick it as an order\'s Fabric Mill Name.'
                        : 'Change the mill name or its contact details. Orders that name it show the new name.'
                }
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                {!isCreate && mill && (
                    <dl className="mb-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Saved name</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">{mill.name}</dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Used in orders</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {usedIn === 0 ? 'Not used' : `${usedIn} ${usedIn === 1 ? 'order' : 'orders'}`}
                            </dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Added</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {formatAddedOn(mill.created_at)}
                                {mill.creator?.name && <span className="font-normal text-slate-500"> by {mill.creator.name}</span>}
                            </dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Last updated</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">{formatAddedOn(mill.updated_at)}</dd>
                        </div>
                    </dl>
                )}

                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <FormField
                        label="Fabric Mill Name"
                        htmlFor="fabric-mill-name"
                        required
                        hint={isCreate ? 'Each name can only be added once.' : undefined}
                        error={errorFor('name')}
                    >
                        {textInput('name', { placeholder: 'e.g. Delta Textile Mills Ltd.', autoFocus: true })}
                    </FormField>

                    <FormField label="Contact Person" htmlFor="fabric-mill-contact_person" error={errorFor('contact_person')}>
                        {textInput('contact_person', { placeholder: 'e.g. Rahim Uddin' })}
                    </FormField>

                    <FormField label="Email" htmlFor="fabric-mill-email" error={errorFor('email')}>
                        {textInput('email', { type: 'email', placeholder: 'e.g. sales@mill.com' })}
                    </FormField>

                    <FormField label="Phone" htmlFor="fabric-mill-phone" error={errorFor('phone')}>
                        {textInput('phone', { type: 'tel', placeholder: 'e.g. +880 1711-000000', maxLength: 50 })}
                    </FormField>

                    <FormField label="Address" htmlFor="fabric-mill-address" error={errorFor('address')} className="md:col-span-2">
                        <textarea
                            id="fabric-mill-address"
                            name="address"
                            rows={3}
                            value={form.address}
                            onChange={(event) => onChange('address', event.target.value)}
                            placeholder="Street, area, city, country"
                            maxLength={1000}
                            aria-invalid={Boolean(errorFor('address'))}
                            className={TEXTAREA_CLASS}
                            disabled={isSubmitting}
                        />
                    </FormField>
                </div>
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
                            <Plus /> {isSubmitting ? 'Creating...' : 'Create Fabric Mill'}
                        </>
                    ) : (
                        <>
                            <Save /> {isSubmitting ? 'Updating...' : 'Update Fabric Mill'}
                        </>
                    )}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
