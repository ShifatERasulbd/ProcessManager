import { Save, Undo2 } from 'lucide-react';

import { FormActions, PrimaryButton } from '@/components/layout/page';
import { CostingTimelineSection, OrderInfoSection, StylesSection } from '@/components/order/orderFormSections';
import { Button } from '@/components/ui/button';

function formatTimestamp(value) {
    if (!value) {
        return '';
    }

    return new Date(value).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * Form for editing an order and all its styles, laid out as the create
 * form. The page owns the state: onChange(name, value) updates a field every
 * style shares; `lineHandlers` (from useStyleLines) change the styles;
 * onDiscard restores the saved values. `order` is the style opened, for the
 * footer note; `savedStyles` holds every saved style by id.
 */
export default function EditForm({
    form,
    order = null,
    savedStyles = {},
    errors = {},
    buyingOffices = [],
    customers = [],
    onCreateBuyingOffice,
    onCreateCustomer,
    onChange,
    lineHandlers,
    canDeleteStyles = false,
    onSubmit,
    onDiscard,
    onCancel,
    isDirty = false,
    isSubmitting = false,
}) {
    const styleCount = form.styles.filter((line) => !line.removed).length;

    const createdNote = order
        ? [
            `Created${order.creator?.name ? ` by ${order.creator.name}` : ''} on ${formatTimestamp(order.created_at)}`,
            order.updated_at && order.updated_at !== order.created_at ? `last updated ${formatTimestamp(order.updated_at)}` : null,
        ].filter(Boolean).join(' · ')
        : '';

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <OrderInfoSection
                form={form}
                errors={errors}
                buyingOffices={buyingOffices}
                customers={customers}
                onCreateBuyingOffice={onCreateBuyingOffice}
                onCreateCustomer={onCreateCustomer}
                onChange={onChange}
                disabled={isSubmitting}
            />

            <StylesSection
                lines={form.styles}
                errors={errors}
                description="Each style is an order of its own, with its own items, files, quantity and composition. A style you add is saved as a new order, starting at IE."
                lineHandlers={lineHandlers}
                editing
                savedStyles={savedStyles}
                canRemoveSaved={canDeleteStyles}
                disabled={isSubmitting}
            />

            <CostingTimelineSection form={form} errors={errors} onChange={onChange} disabled={isSubmitting} />

            <FormActions note={createdNote}>
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="h-10 rounded-xl"
                    onClick={onDiscard}
                    disabled={isSubmitting || !isDirty}
                >
                    <Undo2 /> Discard Changes
                </Button>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    <Save /> {isSubmitting ? 'Updating...' : styleCount > 1 ? `Update Order (${styleCount} styles)` : 'Update Order'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
