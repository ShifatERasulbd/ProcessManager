import { addDays, localDate, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';

/*
 * Each order's IE and CAD deadline, in days, as the server applies it (see
 * App\Http\Controllers\DeadlineController). An order's ie_days and cad_days
 * are null while it has the standard days.
 */

/** What each deadline measures, keyed as the order's fields are (ie_days, cad_days). */
export const STAGES = [
    {
        key: 'ie',
        field: 'ie_days',
        title: 'IE (SMV & CM)',
        description: 'From the day the order is created to the day IE sends SMV & CM back.',
    },
    {
        key: 'cad',
        field: 'cad_days',
        title: 'CAD',
        description: 'From the day the order is created to the day CAD gives the fabric consumption. CAD need not wait for IE.',
    },
];

export const MAX_DEADLINE_DAYS = 365;

/** Until the server says otherwise. */
export const STANDARD_DAYS = { ie_days: 3, cad_days: 3 };

export const daysLabel = (days) => `${days} day${Number(days) === 1 ? '' : 's'}`;

const isSet = (value) => value !== null && value !== undefined && String(value).trim() !== '';

/** Whether the order has an IE or a CAD deadline of its own. */
export const hasOwnDeadline = (order) => isSet(order?.ie_days) || isSet(order?.cad_days);

/** "Style 160 · Jkt · Shifat E Rasul". */
export function orderLabel(order) {
    return [`Style ${order.style}`, order.item_name, order.customer?.name].filter(Boolean).join(' · ');
}

/**
 * The order's two deadlines: { ie, cad }, each { days, own, start, due,
 * status }. `start` is the day the clock starts (for both, the day the order
 * was created: the departments work side by side), `due` the last day,
 * `status` where it stands (see stageStatus; null without a start).
 */
export function deadlinesOf(order, standard = STANDARD_DAYS) {
    const stage = (field, start, end) => {
        const own = isSet(order?.[field]);
        const days = own ? Number(order[field]) : standard[field];

        return {
            days,
            own,
            start: start || null,
            due: start ? addDays(start, days) : null,
            status: start ? stageStatus(start, end || null, days) : null,
        };
    };

    return {
        ie: stage('ie_days', order?.ie_request_date, order?.ie_receive_date),
        cad: stage('cad_days', order?.cad_request_date, order?.cad_completed_at ? localDate(order.cad_completed_at) : null),
    };
}

/** The list's filters; `matches(order, standard)`. */
export const DEADLINE_FILTERS = [
    { value: 'own', label: 'Own deadline', matches: (order) => hasOwnDeadline(order) },
    { value: 'standard', label: 'Standard days', matches: (order) => !hasOwnDeadline(order) },
    { value: 'ie-late', label: 'IE late or overdue', matches: (order, standard) => Boolean(deadlinesOf(order, standard).ie.status?.late) },
    { value: 'cad-late', label: 'CAD late or overdue', matches: (order, standard) => Boolean(deadlinesOf(order, standard).cad.status?.late) },
];

/** The form state of an order's deadlines (null for a new one); blank days are the standard days. */
export function deadlineToForm(order) {
    return {
        order_id: order ? String(order.id) : '',
        ie_days: isSet(order?.ie_days) ? String(order.ie_days) : '',
        cad_days: isSet(order?.cad_days) ? String(order.cad_days) : '',
    };
}

/** Client-side checks, in the server's error format: { field: [message] }. */
export function validateDeadlineForm(form, { needsOrder = false } = {}) {
    const errors = {};

    if (needsOrder && !form.order_id) {
        errors.order_id = ['Pick the order.'];
    }

    for (const stage of STAGES) {
        const days = String(form[stage.field]).trim();
        if (days && (!/^\d+$/.test(days) || Number(days) > MAX_DEADLINE_DAYS)) {
            errors[stage.field] = [`Enter the ${stage.key.toUpperCase()} deadline as whole days, from 0 to ${MAX_DEADLINE_DAYS}.`];
        }
    }

    if (!isSet(form.ie_days) && !isSet(form.cad_days)) {
        errors.ie_days = [
            needsOrder
                ? 'Enter the IE deadline, the CAD deadline or both.'
                : "Enter the IE deadline, the CAD deadline or both. To use the standard days for both, delete the order's deadline.",
        ];
    }

    return errors;
}

/** What the server is sent; blank days as null, the standard days. */
export function formToPayload(form, { withOrder = false } = {}) {
    const days = (value) => (isSet(value) ? Number(String(value).trim()) : null);

    return {
        ...(withOrder ? { order_id: Number(form.order_id) } : {}),
        ie_days: days(form.ie_days),
        cad_days: days(form.cad_days),
    };
}
