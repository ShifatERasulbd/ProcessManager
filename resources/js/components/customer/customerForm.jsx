import { Plus, Save, Undo2, UserPen, UserPlus } from 'lucide-react';

import { formatAddedOn } from '@/components/customer/table';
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

const ordersText = (count) => (count === 1 ? '1 order' : `${count} orders`);

/**
 * Create/edit form for a customer. `form` is { name }.
 * mode "create": a blank form for a new customer.
 * mode "edit": pass the saved `customer` and `onDiscard`. The saved record is shown
 * above the field, and Update and Discard stay disabled until `isDirty`.
 */
export default function CustomerForm({
    mode = 'create',
    customer = null,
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
    const ordersCount = customer?.orders_count ?? 0;

    const hint = isCreate
        ? 'Each name can only be added once.'
        : ordersCount > 0
          ? `Renaming also changes the name shown on the ${ordersCount === 1 ? 'order' : ordersText(ordersCount)} that use it.`
          : undefined;

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={isCreate ? UserPlus : UserPen}
                title={isCreate ? 'New Customer' : 'Edit Customer Details'}
                description={
                    isCreate
                        ? 'Give the customer a name so it can be picked on orders.'
                        : "Change the name shown on orders and in the order form's customer list."
                }
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                {!isCreate && customer && (
                    <dl className="mb-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100 sm:grid-cols-3">
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Saved name</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">{customer.name}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-500">Used on</dt>
                            <dd className="mt-1 text-sm font-semibold text-slate-800">{ordersText(ordersCount)}</dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Added</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {formatAddedOn(customer.created_at)}
                                {customer.creator?.name && (
                                    <span className="font-normal text-slate-500"> by {customer.creator.name}</span>
                                )}
                            </dd>
                        </div>
                    </dl>
                )}

                <FormField
                    label="Customer Name"
                    htmlFor="customer-name"
                    required
                    hint={hint}
                    error={errors.name?.[0]}
                    className="max-w-md"
                >
                    <Input
                        id="customer-name"
                        name="name"
                        value={form.name}
                        onChange={(event) => onChange('name', event.target.value)}
                        placeholder={isCreate ? 'e.g. LIDL' : customer?.name}
                        maxLength={255}
                        aria-invalid={Boolean(errors.name)}
                        className={FIELD_INPUT_CLASS}
                        disabled={isSubmitting}
                        autoFocus
                    />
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
                            <Plus /> {isSubmitting ? 'Creating...' : 'Create Customer'}
                        </>
                    ) : (
                        <>
                            <Save /> {isSubmitting ? 'Updating...' : 'Update Customer'}
                        </>
                    )}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
