import { formatPrice } from '@/components/order/sourcingOptions';

/*
 * An order's costing, filled in by the merchandiser: the freight and duty
 * costs, and any other costs, each with its own name, all in US dollars.
 */

const AMOUNT_PATTERN = /^\d{1,8}(\.\d{1,4})?$/;

let nextKey = 0;

/** "12.5000" → "12.5", so the field shows what was typed; null → "". */
function amountInput(value) {
    return value === null || value === undefined || value === '' ? '' : String(Number(value));
}

/** A blank other cost: `key` only tells the rows apart on the page. */
export function newOtherCost() {
    nextKey += 1;
    return { key: `cost-${nextKey}`, label: '', amount: '' };
}

/** An order's saved costing as form values ("" for none). */
export function costingForm(order) {
    return {
        freight_cost: amountInput(order?.freight_cost),
        duty_cost: amountInput(order?.duty_cost),
        other_costs: (order?.other_costs ?? []).map((cost) => ({ ...newOtherCost(), label: cost.label ?? '', amount: amountInput(cost.amount) })),
    };
}

/** What the server takes: amounts as typed, null for none; the rows' keys left out. */
export function toCostingPayload(form) {
    const amount = (value) => (String(value ?? '').trim() === '' ? null : String(value).trim());

    return {
        freight_cost: amount(form.freight_cost),
        duty_cost: amount(form.duty_cost),
        other_costs: form.other_costs.map((cost) => ({ label: cost.label.trim(), amount: amount(cost.amount) })),
    };
}

/** For comparing a form with the saved one: the values without the rows' keys. */
export function costingValues(form) {
    return JSON.stringify(toCostingPayload(form));
}

/** Errors in the server's shape: "freight_cost", "other_costs.N.label", "other_costs.N.amount". */
export function validateCosting(form) {
    const errors = {};
    const checkAmount = (field, value, noun) => {
        const typed = String(value ?? '').trim();
        if (typed !== '' && !AMOUNT_PATTERN.test(typed)) {
            errors[field] = [`Enter the ${noun} in US dollars, such as 2.35 (at most 4 decimals).`];
        }
    };

    checkAmount('freight_cost', form.freight_cost, 'freight cost');
    checkAmount('duty_cost', form.duty_cost, 'duty cost');

    form.other_costs.forEach((cost, index) => {
        if (cost.label.trim() === '') {
            errors[`other_costs.${index}.label`] = ['Name this cost.'];
        }
        if (String(cost.amount ?? '').trim() === '') {
            errors[`other_costs.${index}.amount`] = ['Enter the amount.'];
        } else {
            checkAmount(`other_costs.${index}.amount`, cost.amount, 'amount');
        }
    });

    return errors;
}

/** The costs added up (`costs` is an order, or form values); null while none is entered. */
export function costingTotal(costs) {
    const amounts = [costs?.freight_cost, costs?.duty_cost, ...(costs?.other_costs ?? []).map((cost) => cost.amount)]
        .map((value) => String(value ?? '').trim())
        .filter((value) => value !== '' && !Number.isNaN(Number(value)));

    return amounts.length === 0 ? null : amounts.reduce((sum, value) => sum + Number(value), 0);
}

/** "$24.50 total" for the order's menu, or "Not filled". */
export function costingSummary(order) {
    const total = costingTotal(order);
    return total === null ? 'Not filled' : `${formatPrice(total)} total`;
}
