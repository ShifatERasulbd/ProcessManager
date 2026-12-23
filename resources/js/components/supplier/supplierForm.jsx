import { Plus, Save, Truck, Undo2, X } from 'lucide-react';

import CreatableSelect from '@/components/creatable-select';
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
 * Create/edit form for a supplier. `form` is { name, supplier_category_id,
 * contact_person, email, phone, address }, all strings.
 * `categories` is the category list ({ id, name }); `onCreateCategory(name)`
 * adds a missing one and resolves to it (leave it out for users who may not).
 * mode "create": a blank form for a new supplier.
 * mode "edit": pass the saved `supplier` and `onDiscard`. Who added it is shown
 * above the fields, and Update and Discard stay disabled until `isDirty`.
 */
export default function SupplierForm({
    mode = 'create',
    supplier = null,
    form,
    errors = {},
    categories = [],
    categoriesLoading = false,
    categoriesError = '',
    onCreateCategory,
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
}) {
    const isCreate = mode === 'create';
    const errorFor = (name) => errors[name]?.[0];

    const textInput = (name, { type = 'text', placeholder, maxLength = 255, autoFocus = false } = {}) => (
        <Input
            id={`supplier-${name}`}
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
                icon={Truck}
                title={isCreate ? 'New Supplier' : 'Edit Supplier Details'}
                description={
                    isCreate
                        ? 'Only the name is required. Add contact details so the team can reach the supplier.'
                        : 'Change the supplier name or its contact details.'
                }
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                {!isCreate && supplier && (
                    <dl className="mb-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100 sm:grid-cols-3">
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Saved name</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">{supplier.name}</dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Added</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {formatAddedOn(supplier.created_at)}
                                {supplier.creator?.name && (
                                    <span className="font-normal text-slate-500"> by {supplier.creator.name}</span>
                                )}
                            </dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Last updated</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {formatAddedOn(supplier.updated_at)}
                            </dd>
                        </div>
                    </dl>
                )}

                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <FormField
                        label="Supplier Name"
                        htmlFor="supplier-name"
                        required
                        hint={isCreate ? 'Each name can only be added once.' : undefined}
                        error={errorFor('name')}
                    >
                        {textInput('name', { placeholder: 'e.g. Alpha Fabrics Ltd.', autoFocus: true })}
                    </FormField>

                    <FormField
                        label="Category"
                        htmlFor="supplier-supplier_category_id"
                        hint={
                            onCreateCategory
                                ? 'Optional. Pick a category, or type a new name to add it.'
                                : 'Optional. Pick a category.'
                        }
                        error={errorFor('supplier_category_id') || categoriesError || undefined}
                    >
                        <div className="flex items-center gap-2">
                            <div className="min-w-0 flex-1">
                                <CreatableSelect
                                    id="supplier-supplier_category_id"
                                    value={form.supplier_category_id}
                                    options={categories}
                                    onChange={(id) => onChange('supplier_category_id', id)}
                                    onCreate={onCreateCategory}
                                    placeholder={categoriesLoading ? 'Loading categories...' : 'Select category'}
                                    searchPlaceholder={onCreateCategory ? 'Search or type a new category' : 'Search categories'}
                                    emptyText={onCreateCategory ? 'No categories yet. Type a name to add one.' : 'No categories yet.'}
                                    footerHint="Not in the list? Ask someone who manages supplier categories to add it."
                                    noun="category"
                                    maxLength={100}
                                    invalid={Boolean(errorFor('supplier_category_id'))}
                                    disabled={isSubmitting || categoriesLoading}
                                />
                            </div>
                            {form.supplier_category_id && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="shrink-0 rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                    onClick={() => onChange('supplier_category_id', '')}
                                    disabled={isSubmitting}
                                    aria-label="Clear category"
                                    title="Clear"
                                >
                                    <X />
                                </Button>
                            )}
                        </div>
                    </FormField>

                    <FormField label="Contact Person" htmlFor="supplier-contact_person" error={errorFor('contact_person')}>
                        {textInput('contact_person', { placeholder: 'e.g. Rahim Uddin' })}
                    </FormField>

                    <FormField label="Email" htmlFor="supplier-email" error={errorFor('email')}>
                        {textInput('email', { type: 'email', placeholder: 'e.g. sales@supplier.com' })}
                    </FormField>

                    <FormField label="Phone" htmlFor="supplier-phone" error={errorFor('phone')}>
                        {textInput('phone', { type: 'tel', placeholder: 'e.g. +880 1711-000000', maxLength: 50 })}
                    </FormField>

                    <FormField label="Address" htmlFor="supplier-address" error={errorFor('address')} className="md:col-span-2">
                        <textarea
                            id="supplier-address"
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
                            <Plus /> {isSubmitting ? 'Creating...' : 'Create Supplier'}
                        </>
                    ) : (
                        <>
                            <Save /> {isSubmitting ? 'Updating...' : 'Update Supplier'}
                        </>
                    )}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
