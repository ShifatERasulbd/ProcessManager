import { StatusPill } from '@/components/layout/page';
import { describeVariance, formatOrderDate, submissionVariance } from '@/components/order/orderOptions';

/*
 * Helpers shared by the IE Technical list and form. SMV & CM are requested
 * from IE the day the order is created, within the order's deadline in days
 * (set on the Deadline page), received back, then authorized by IE &
 * Technical. No date is edited here: the server sets the request date when
 * the order is created, the receive date the day SMV & CM are both saved and
 * the authorization date the day they are authorized.
 */

// The fields of an order's procedure, as the server names them.
export const IE_FIELDS = ['ie_request_date', 'ie_deadline_days', 'ie_receive_date', 'smv', 'cm', 'authorized_on'];

// What is entered after the order is created, the dates by the server.
const ENTERED_FIELDS = ['ie_receive_date', 'smv', 'cm', 'authorized_on'];

const isBlank = (value) => String(value ?? '').trim() === '';

export const DEFAULT_DEADLINE_DAYS = 3;

/**
 * The form values of a saved procedure (null when not started yet), and
 * `authorized`, whether to authorize the SMV & CM. An order without its own
 * deadline has the standard days.
 */
export function recordToForm(record, defaultDays = DEFAULT_DEADLINE_DAYS) {
    const form = Object.fromEntries(IE_FIELDS.map((field) => [field, String(record?.[field] ?? '')]));
    form.ie_deadline_days = String(record?.ie_deadline_days ?? defaultDays);
    form.authorized = Boolean(record?.authorized_on);

    return form;
}

/** The receive date the form would save: kept, today once SMV & CM are both in, or '' while one is blank. */
export function receiveDateOf(form, today = todayIso()) {
    return isBlank(form.smv) || isBlank(form.cm) ? '' : form.ie_receive_date || today;
}

/** The authorization date the form would save: kept, today when authorizing now, or '' when not authorized. */
export function authorizedOnOf(form, today = todayIso()) {
    return form.authorized ? form.authorized_on || today : '';
}

export const emptyIeForm = recordToForm(null);

/** The days IE has to answer: the order's own deadline, else the standard days. */
export function deadlineOf(record, defaultDays) {
    const value = record?.ie_deadline_days;
    const days = value === null || value === undefined || String(value).trim() === '' ? NaN : Number(value);

    return Number.isInteger(days) && days >= 0 ? days : defaultDays;
}

/** What the server is sent: the SMV & CM (blank as null, which clears them) and whether they are authorized. */
export function formToPayload(form) {
    return {
        smv: String(form.smv ?? '').trim() || null,
        cm: String(form.cm ?? '').trim() || null,
        authorized: form.authorized,
    };
}

/** Today as "YYYY-MM-DD" in the user's time zone. */
export function todayIso() {
    const now = new Date();
    const pad = (value) => String(value).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/** "YYYY-MM-DD" of a timestamp, in the user's time zone. */
export function localDate(value) {
    const date = new Date(value);
    const pad = (part) => String(part).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** "2026-12-01" plus 3 days → "2026-12-04". */
export function addDays(date, days) {
    const value = new Date(`${date}T00:00:00`);
    value.setDate(value.getDate() + days);
    const pad = (part) => String(part).padStart(2, '0');
    return `${value.getFullYear()}-${pad(value.getMonth() + 1)}-${pad(value.getDate())}`;
}

/**
 * The sheet's "Delay or Advance": days past the deadline that SMV & CM came
 * back (positive a delay, negative an advance, 0 on time); null until both
 * dates are in. Same rule as IeTechnical on the server.
 */
export function deadlineVariance(requested, received, deadline) {
    const days = submissionVariance(requested, received);
    return days === null ? null : days - deadline;
}

/**
 * Where IE stands: { label, tone, waiting, late }. Once SMV & CM are back it
 * is a delay or an advance; while waiting it counts down to the deadline.
 */
export function stageStatus(requested, received, deadline, today = todayIso()) {
    if (received) {
        if (!requested) {
            return { label: 'No request date', tone: 'slate', waiting: false, late: false };
        }

        const variance = deadlineVariance(requested, received, deadline);
        return { ...describeVariance(variance), waiting: false, late: variance > 0 };
    }

    if (!requested) {
        return { label: 'Not requested', tone: 'slate', waiting: false, late: false };
    }

    const daysLeft = deadline - submissionVariance(requested, today);
    if (daysLeft > 0) {
        return { label: `Due in ${daysLeft} day${daysLeft > 1 ? 's' : ''}`, tone: 'amber', waiting: true, late: false };
    }
    if (daysLeft === 0) {
        return { label: 'Due today', tone: 'amber', waiting: true, late: false };
    }

    const overdue = Math.abs(daysLeft);
    return { label: `${overdue} day${overdue > 1 ? 's' : ''} overdue`, tone: 'red', waiting: true, late: true };
}

/** The status of a saved procedure (or of the form). */
export function ieStatus(record, defaultDays) {
    return stageStatus(record?.ie_request_date || null, record?.ie_receive_date || null, deadlineOf(record, defaultDays));
}

export function StagePill({ status }) {
    return (
        <StatusPill tone={status.tone} className="normal-case">
            {status.label}
        </StatusPill>
    );
}

/** SMV as in the sheet: "20", "12.35". */
export function formatSmv(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return Number(value).toLocaleString('en-US', { maximumFractionDigits: 2 });
}

/** CM in dollars: "$1.50". */
export function formatCm(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return `$${Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

/** Client-side checks, in the server's error format: { field: [message] }. */
export function validateIeForm(form) {
    const errors = {};

    const amount = /^\d+(\.\d{1,2})?$/;
    if (String(form.smv).trim() && !amount.test(String(form.smv).trim())) {
        errors.smv = ['Enter the SMV as a number with at most 2 decimals.'];
    }
    if (String(form.cm).trim() && !amount.test(String(form.cm).trim())) {
        errors.cm = ['Enter the CM as a number with at most 2 decimals.'];
    }

    return errors;
}

/**
 * The list's status filters; `matches(record, defaultDays)` takes the order's
 * procedure (null when not started).
 */
export const PROCEDURE_FILTERS = [
    {
        value: 'not-started',
        label: 'Not started',
        // Requested automatically, but nothing entered since.
        matches: (record) => !record || ENTERED_FIELDS.every((field) => !record[field]),
    },
    {
        value: 'waiting-ie',
        label: 'Waiting on IE',
        matches: (record, defaultDays) => ieStatus(record, defaultDays).waiting,
    },
    {
        value: 'late',
        label: 'Late or overdue',
        matches: (record, defaultDays) => ieStatus(record, defaultDays).late,
    },
    {
        value: 'to-authorize',
        label: 'To authorize',
        matches: (record) => Boolean(record?.ie_receive_date) && !record?.authorized_on,
    },
    {
        value: 'authorized',
        label: 'Authorized',
        matches: (record) => Boolean(record?.authorized_on),
    },
];

const days = (value) => `${value} day${Number(value) === 1 ? '' : 's'}`;
const date = (value) => formatOrderDate(String(value).slice(0, 10));

/** How each saved field of the procedure reads in its history (see OrderSidePanel). */
export const IE_HISTORY_FIELDS = {
    ie_request_date: { label: 'Requested from IE', format: date },
    ie_receive_date: { label: 'Received from IE', format: date },
    smv: { label: 'SMV', format: formatSmv },
    cm: { label: 'CM', format: formatCm },
    authorized_on: { label: 'Authorized on', format: date },
    signature_path: { label: 'Signature', format: (signed) => (signed ? 'Signed' : 'None') },
    ie_deadline_days: { label: 'IE deadline', format: days },
    cad_deadline_days: { label: 'CAD deadline', format: days },
};

/** A date the server sets on save, for a form: the saved one, or the one saving would set. */
export function dateOnSave(date, saved, emptyLabel) {
    if (!date) {
        return emptyLabel;
    }

    return date === saved ? formatOrderDate(date) : `${formatOrderDate(date)} (today, when saved)`;
}
