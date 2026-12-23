import { CalendarDays, ClipboardList, Layers } from 'lucide-react';

import { FIELD_INPUT_CLASS, FormField, FormSection } from '@/components/layout/page';
import { BuyerDeadlinePill } from '@/components/order/orderOptions';
import StyleLines from '@/components/order/styleLines';
import CreatableSelect from '@/components/creatable-select';
import { Input } from '@/components/ui/input';

/*
 * The sections the create and edit order forms share, so both look the same.
 * Each takes the form state, its errors ({ field: [message] }) and
 * onChange(name, value) for the fields every style shares.
 */

function DateInput({ name, form, errors, onChange, disabled }) {
    return (
        <Input
            id={`order-${name}`}
            type="date"
            value={form[name] || ''}
            onChange={(event) => onChange(name, event.target.value)}
            aria-invalid={Boolean(errors[name]?.[0])}
            className={FIELD_INPUT_CLASS}
            disabled={disabled}
        />
    );
}

/** The buying office and customer, picked or added on the spot. */
export function OrderInfoSection({
    form,
    errors = {},
    buyingOffices = [],
    customers = [],
    onCreateBuyingOffice,
    onCreateCustomer,
    onChange,
    disabled = false,
}) {
    const errorFor = (name) => errors[name]?.[0];

    return (
        <FormSection
            icon={ClipboardList}
            title="Order Information"
            description="The buying office and customer of every style in this order."
            className="grid grid-cols-1 gap-6 md:grid-cols-2"
        >
            <FormField label="Buying Office Name" htmlFor="order-buying_office_id" required error={errorFor('buying_office_id')}>
                <CreatableSelect
                    id="order-buying_office_id"
                    value={form.buying_office_id}
                    options={buyingOffices}
                    onChange={(id) => onChange('buying_office_id', id)}
                    onCreate={onCreateBuyingOffice}
                    placeholder="Select buying office"
                    searchPlaceholder="Search or type a new office"
                    emptyText="No buying offices yet. Type a name to add one."
                    noun="buying office"
                    maxLength={100}
                    invalid={Boolean(errorFor('buying_office_id'))}
                    disabled={disabled}
                />
            </FormField>

            <FormField label="Customer Name" htmlFor="order-customer_id" required error={errorFor('customer_id')}>
                <CreatableSelect
                    id="order-customer_id"
                    value={form.customer_id}
                    options={customers}
                    onChange={(id) => onChange('customer_id', id)}
                    onCreate={onCreateCustomer}
                    placeholder="Select customer"
                    searchPlaceholder="Search or type a new customer"
                    emptyText="No customers yet. Type a name to add one."
                    noun="customer"
                    maxLength={255}
                    invalid={Boolean(errorFor('customer_id'))}
                    disabled={disabled}
                />
            </FormField>
        </FormSection>
    );
}

/**
 * The style repeater (see StyleLines). `lineHandlers` comes from
 * useStyleLines; the other props go to StyleLines as they are.
 */
export function StylesSection({ lines, errors = {}, description, lineHandlers, ...props }) {
    const count = lines.filter((line) => !line.removed).length;

    return (
        <FormSection icon={Layers} title={`Styles (${count})`} description={description}>
            <StyleLines lines={lines} errors={errors} {...lineHandlers} {...props} />
            {errors.attachments?.[0] && <p data-form-error className="mt-3 text-xs text-red-500">{errors.attachments[0]}</p>}
        </FormSection>
    );
}

/**
 * The dates every style shares: when the inquiry arrived and the buyer
 * deadline, the day the buyer wants the costing by, which the merchandiser
 * gives (saved as costing_requested_date). Both are required.
 */
export function CostingTimelineSection({ form, errors = {}, onChange, disabled = false }) {
    const errorFor = (name) => errors[name]?.[0];
    const dateInput = (name) => <DateInput name={name} form={form} errors={errors} onChange={onChange} disabled={disabled} />;

    return (
        <FormSection
            icon={CalendarDays}
            title="Costing Timeline"
            description="When the inquiry arrived and the buyer's deadline for the costing, for every style."
            className="grid grid-cols-1 gap-6 md:grid-cols-2"
        >
            <FormField label="Inquiry Receiving Date" htmlFor="order-inquiry_date" required error={errorFor('inquiry_date')}>
                {dateInput('inquiry_date')}
            </FormField>

            <FormField
                label="Buyer Deadline"
                htmlFor="order-costing_requested_date"
                required
                hint={
                    form.costing_requested_date ? (
                        <span className="inline-flex items-center gap-2">
                            The day the buyer wants the costing by. <BuyerDeadlinePill order={form} />
                        </span>
                    ) : (
                        'The day the buyer wants the costing by.'
                    )
                }
                error={errorFor('costing_requested_date')}
            >
                {dateInput('costing_requested_date')}
            </FormField>
        </FormSection>
    );
}
