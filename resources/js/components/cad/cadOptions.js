import { addDays, localDate, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';
import { noticeToast } from '@/lib/notice-toast';

/*
 * CAD gives one thing per order: its fabric consumption per piece, in yards
 * or meters. It is requested from CAD (Fab Cons) the day the order is
 * created, side by side with IE and the sample department, and received the
 * day the consumption is first saved (the server sets both dates); the delay
 * or advance is measured against the order's CAD deadline.
 */

/** The units of the fabric consumption, per piece; the server takes `value`. */
export const CONSUMPTION_UNITS = [
    { value: 'yds', label: 'Yards' },
    { value: 'm', label: 'Meters' },
];

export const DEFAULT_CONSUMPTION_UNIT = 'yds';

export const CAD_FIELDS = ['order_id', 'fabric_consumption', 'fabric_consumption_unit'];

// More than 0, up to 4 decimals, as the server keeps it.
const CONSUMPTION_PATTERN = /^\d+(\.\d{1,4})?$/;

/** A number as entered: trailing zeros of the server's 4 decimals dropped ("1.8500" → "1.85"). */
function trimmed(value) {
    return value === null || value === undefined || value === '' ? '' : String(Number(value));
}

/** The form values for a saved entry (null for a new one). */
export function entryToForm(entry) {
    return {
        order_id: entry?.order?.id ? String(entry.order.id) : '',
        fabric_consumption: trimmed(entry?.fabric_consumption),
        fabric_consumption_unit: entry?.fabric_consumption_unit || DEFAULT_CONSUMPTION_UNIT,
    };
}

export const EMPTY_CAD_FORM = entryToForm(null);

/** What the server takes: the order id as a number, the consumption as typed. */
export function formToPayload(form) {
    return {
        order_id: form.order_id ? Number(form.order_id) : null,
        fabric_consumption: String(form.fabric_consumption ?? '').trim(),
        fabric_consumption_unit: form.fabric_consumption_unit,
    };
}

/** Quick checks before sending, in Laravel's error shape; the server does the full validation. */
export function validateCadForm(form) {
    const errors = {};

    if (!form.order_id) {
        errors.order_id = ['Choose the order this entry is for.'];
    }

    const consumption = String(form.fabric_consumption ?? '').trim();
    if (consumption === '') {
        errors.fabric_consumption = ['Enter the fabric consumption per piece.'];
    } else if (!CONSUMPTION_PATTERN.test(consumption)) {
        errors.fabric_consumption = ['Enter the fabric consumption as a number, with at most 4 decimals.'];
    } else if (Number(consumption) <= 0) {
        errors.fabric_consumption = ['The fabric consumption must be more than 0.'];
    }

    return errors;
}

/** "1.85 yds/pc", "1.7 m/pc"; "—" without a consumption. */
export function formatConsumption(value, unit) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    return `${Number(value).toLocaleString('en-US', { maximumFractionDigits: 4 })} ${unit || ''}/pc`.replace(' /pc', '/pc');
}

// Where an order on the CAD sheet stands; `entry` is its CAD entry (null until entered).
const CAD_STATUSES = {
    waiting: { label: 'Waiting for CAD', tone: 'amber' },
    complete: { label: 'Received', tone: 'emerald' },
};

/** "complete" once CAD has given the fabric consumption, else "waiting". */
export function cadStatus(entry) {
    return entry?.fabric_consumption !== null && entry?.fabric_consumption !== undefined ? 'complete' : 'waiting';
}

export function cadStatusInfo(status) {
    return CAD_STATUSES[status] ?? CAD_STATUSES.waiting;
}

/**
 * CAD's deadline for an order from the CAD list: the order's days (its own,
 * else the standard, as the server sends them), when it is due, and where it stands (see
 * stageStatus): counting down from the request (`cad_requested_on`, the day
 * the order was created) until the fabric consumption is received, then a
 * delay or an advance. Null without a request date or days.
 */
export function cadDeadline(order) {
    if (!order?.cad_requested_on || order.cad_deadline_days === null || order.cad_deadline_days === undefined) {
        return null;
    }

    const days = Number(order.cad_deadline_days);
    const completed = order.cad_entry?.completed_at ? localDate(order.cad_entry.completed_at) : null;

    return {
        days,
        due: addDays(order.cad_requested_on, days),
        status: stageStatus(order.cad_requested_on, completed, days),
    };
}

export const CAD_FILTERS = [
    ...Object.entries(CAD_STATUSES).map(([value, { label }]) => ({ value, label })),
    { value: 'late', label: 'Late' },
];

/** Whether an order of the CAD list shows under a filter: "all", a status, or "late" (overdue, or received late). */
export function matchesCadFilter(order, filter) {
    if (filter === 'all') {
        return true;
    }

    return filter === 'late' ? Boolean(cadDeadline(order)?.status.late) : cadStatus(order.cad_entry) === filter;
}

/** The toast after creating an entry, from who the server emailed: { tone, text }. */
export function cadNoticeToast(notifications = []) {
    return noticeToast('CAD entry created', notifications);
}
