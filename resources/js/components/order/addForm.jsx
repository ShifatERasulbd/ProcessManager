import { RotateCcw, Save } from 'lucide-react';

import { FormActions, PrimaryButton } from '@/components/layout/page';
import { CostingTimelineSection, OrderInfoSection, StylesSection } from '@/components/order/orderFormSections';
import { Button } from '@/components/ui/button';

/**
 * Form for creating an order with one or more styles. The page owns the
 * state: onChange(name, value) updates a field every style shares;
 * `lineHandlers` (from useStyleLines) change the styles.
 */
export default function AddForm({
    form,
    errors = {},
    buyingOffices = [],
    customers = [],
    onCreateBuyingOffice,
    onCreateCustomer,
    onChange,
    lineHandlers,
    onSubmit,
    onReset,
    onCancel,
    isSubmitting = false,
}) {
    const styleCount = form.styles.length;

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
                description="Each style is saved as an order of its own, with its own items, files, quantity and composition."
                lineHandlers={lineHandlers}
                disabled={isSubmitting}
            />

            {/* The server sets the requested date to the day the order is created. */}
            <CostingTimelineSection form={form} errors={errors} onChange={onChange} disabled={isSubmitting} />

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
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onReset} disabled={isSubmitting}>
                    <RotateCcw /> Reset Form
                </Button>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting}>
                    <Save /> {isSubmitting ? 'Creating...' : styleCount > 1 ? `Create Order (${styleCount} styles)` : 'Create Order'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
