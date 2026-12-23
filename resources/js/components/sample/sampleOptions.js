import { stageStatus, todayIso } from '@/components/ieTechnical/ieTechnicalOptions';
import { formatOrderDate } from '@/components/order/orderOptions';

export const SAMPLE_FIELDS = [
    'order_id',
    'dev_sample_qty',
    'submission_date',
];

/** The form values for a saved entry (null for a new one, submitted today unless changed). */
export function sampleToForm(sample) {
    return {
        order_id: sample?.order?.id ? String(sample.order.id) : '',
        dev_sample_qty: sample?.dev_sample_qty !== null && sample?.dev_sample_qty !== undefined ? String(sample.dev_sample_qty) : '',
        submission_date: sample ? sample.submission_date || '' : todayIso(),
    };
}

export const EMPTY_SAMPLE_FORM = sampleToForm(null);

/** What the server takes. */
export function formToPayload(form) {
    const qty = String(form.dev_sample_qty ?? '').trim();

    return {
        order_id: form.order_id ? Number(form.order_id) : null,
        dev_sample_qty: qty !== '' ? Number(qty) : null,
        submission_date: String(form.submission_date ?? '').trim() || null,
    };
}

/**
 * Quick checks before sending, in Laravel's error shape; the server does the
 * full validation. `savedSubmission` is the day an edited entry already has
 * (it may stay, though it is past).
 */
export function validateSampleForm(form, savedSubmission = null) {
    const errors = {};

    if (!form.order_id) {
        errors.order_id = ['Choose the order this entry is for.'];
    }

    const qty = String(form.dev_sample_qty ?? '').trim();
    if (qty === '') {
        errors.dev_sample_qty = ['Enter how many pieces the dev sample needs.'];
    } else if (!/^\d+$/.test(qty) || Number(qty) < 1) {
        errors.dev_sample_qty = ['Enter a whole number of pieces, at least 1.'];
    }

    const submitted = String(form.submission_date ?? '').trim();
    if (submitted === '') {
        errors.submission_date = ['Enter the day the sample was submitted.'];
    } else if (submitted !== savedSubmission && submitted < todayIso()) {
        errors.submission_date = ['The submission date cannot be before today.'];
    }

    return errors;
}

/** Until the server says otherwise (config sample.deadline_days). */
export const DEFAULT_SAMPLE_DEADLINE_DAYS = 3;

/*
 * The dates are set, not entered: the submission is requested the day the
 * order is created (side by side with IE and CAD), and submitted the day the
 * sample entry is first saved. The delay or advance is measured against the
 * sample deadline.
 */

/**
 * Where a saved entry's submission stands, as a pill: a delay, an advance or
 * on time (see stageStatus); from the entry's `requested_date`,
 * `submission_date` and `deadline_days`, as the server sends them.
 */
export function sampleStage(sample) {
    return stageStatus(
        sample?.requested_date || null,
        sample?.submission_date || null,
        Number(sample?.deadline_days ?? DEFAULT_SAMPLE_DEADLINE_DAYS),
    );
}

/**
 * Where an order of the sample sheet stands: counting down from the request
 * (the day the order was created) while it waits for its entry, then a delay
 * or an advance. Null without a request date.
 */
export function orderSampleStage(order) {
    if (!order?.sample_requested_date) {
        return null;
    }

    return stageStatus(
        order.sample_requested_date,
        order.sample?.submission_date || null,
        Number(order.sample_deadline_days ?? DEFAULT_SAMPLE_DEADLINE_DAYS),
    );
}

/** "15 pcs", "No", or "—" when not entered. */
export function devSampleLabel(sample) {
    if (!sample) {
        return '—';
    }

    if (!sample.dev_sample_required) {
        return 'No';
    }

    return sample.dev_sample_qty ? `${Number(sample.dev_sample_qty).toLocaleString()} pcs` : 'Yes';
}

// The sheet's filter, on its rows (orders): no sample submitted yet, late or overdue, or submitted.
export const SHEET_FILTERS = [
    { value: 'none', label: 'Waiting for sample', test: (order) => !order.sample },
    { value: 'late', label: 'Late or overdue', test: (order) => Boolean(orderSampleStage(order)?.late) },
    { value: 'submitted', label: 'Submitted', test: (order) => Boolean(order.sample) },
];

const date = (value) => formatOrderDate(String(value).slice(0, 10));

/** How each saved field of an entry reads in its history (see OrderSidePanel). */
export const SAMPLE_HISTORY_FIELDS = {
    dev_sample_required: { label: 'Dev Sample Required', format: (value) => (value ? 'Yes' : 'No') },
    dev_sample_qty: { label: 'Dev Sample Requirement', format: (value) => `${Number(value).toLocaleString()} pcs` },
    requested_date: { label: 'Submission Requested', format: date },
    submission_date: { label: 'Submitted', format: date },
};
