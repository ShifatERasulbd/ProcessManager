import { StatusPill } from '@/components/layout/page';

/*
 * Constants and helpers shared by the order add form, edit form and table.
 * Each form keeps its own fields; only these values and rules are shared.
 */

// Must match Order::ITEM_TYPES on the server.
export const ITEM_TYPES = ['Image', 'Techpack', 'Physical Sample'];

const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

/**
 * The files each "Item Received" type takes. `field` must match
 * Order::ATTACHMENT_FIELDS; `extensions` and `maxMb` must match the file rules
 * in OrderController.
 */
export const ATTACHMENT_TYPES = {
    Image: {
        field: 'image',
        kind: 'image',
        title: 'Images',
        noun: 'image',
        extensions: IMAGE_EXTENSIONS,
        accept: 'image/jpeg,image/png,image/webp,image/gif',
        formats: 'JPG, PNG, WEBP or GIF',
        maxMb: 10,
    },
    Techpack: {
        field: 'techpack',
        kind: 'document',
        title: 'Techpack',
        noun: 'techpack',
        extensions: ['pdf', 'xls', 'xlsx'],
        accept: '.pdf,.xls,.xlsx,application/pdf,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        formats: 'PDF or Excel (.xls, .xlsx)',
        maxMb: 20,
    },
    'Physical Sample': {
        field: 'physical_sample',
        kind: 'image',
        title: 'Physical Sample Photos',
        noun: 'sample photo',
        extensions: IMAGE_EXTENSIONS,
        accept: 'image/jpeg,image/png,image/webp,image/gif',
        formats: 'JPG, PNG, WEBP or GIF',
        maxMb: 10,
    },
};

// PHP accepts at most 20 files in one request (max_file_uploads).
export const MAX_FILES_PER_SAVE = 20;

const noNewFiles = { image: [], techpack: [], physical_sample: [] };

// The longest composition text; matches OrderController.
export const MAX_COMPOSITION_LENGTH = 500;

// The longest color and size texts; match OrderController.
export const MAX_COLOR_SIZE_LENGTH = 255;

let lineKey = 0;

/**
 * A style not saved yet. `key` only identifies the line on the page; it is
 * not sent. `attachments` holds the files picked for it, by
 * ATTACHMENT_TYPES field.
 */
export function newStyleLine(copyFrom = null) {
    lineKey += 1;

    return {
        key: lineKey,
        style: '',
        item_name: copyFrom?.item_name ?? '',
        item_received: copyFrom ? [...copyFrom.item_received] : [],
        order_qty: copyFrom?.order_qty ?? '',
        dev_sample_qty: copyFrom?.dev_sample_qty ?? '',
        color: copyFrom?.color ?? '',
        size: copyFrom?.size ?? '',
        composition: copyFrom?.composition ?? '',
        attachments: noNewFiles,
    };
}

/**
 * The create form: what every style shares (the buyer deadline is
 * `costing_requested_date`), then `styles`, one line per style, each saved
 * as an order of its own.
 */
export function emptyNewOrderForm() {
    return {
        buying_office_id: '',
        customer_id: '',
        inquiry_date: '',
        costing_requested_date: '',
        styles: [newStyleLine()],
    };
}

/**
 * A saved style (an order from the API) as a line of the edit form, every
 * field a string. `remove_attachment_ids` lists its saved files to delete on
 * save; `removed` marks the style itself for deletion.
 */
function savedStyleLine(order) {
    lineKey += 1;

    return {
        key: lineKey,
        id: order.id,
        style: order.style || '',
        item_name: order.item_name || '',
        item_received: Array.isArray(order.item_received) ? order.item_received : [],
        order_qty: order.order_qty != null ? String(order.order_qty) : '',
        dev_sample_qty: order.dev_sample_qty != null ? String(order.dev_sample_qty) : '',
        color: order.color || '',
        size: order.size || '',
        composition: order.composition || '',
        attachments: noNewFiles,
        remove_attachment_ids: [],
        removed: false,
    };
}

/**
 * The edit form for an order's styles (from GET /api/orders/{id}/styles):
 * the shared fields as `order` (the style opened) has them, dates
 * "YYYY-MM-DD", then one line per style.
 */
export function savedOrderForm(order, styles) {
    return {
        buying_office_id: order?.buying_office_id != null ? String(order.buying_office_id) : '',
        customer_id: order?.customer_id != null ? String(order.customer_id) : '',
        inquiry_date: order?.inquiry_date || '',
        costing_requested_date: order?.costing_requested_date || '',
        styles: styles.map(savedStyleLine),
    };
}

/** Errors without any of the styles' ("styles.N...."), for when lines move. */
export const withoutStyleErrors = (errors) =>
    Object.fromEntries(Object.entries(errors).filter(([key]) => !key.startsWith('styles.') && key !== 'attachments'));

/**
 * Ticks or unticks an "Item Received" type. Unticking drops the files picked
 * for it; its saved files are deleted by the server when the order is saved.
 */
export function toggleItemReceived(form, type) {
    if (!form.item_received.includes(type)) {
        return { ...form, item_received: [...form.item_received, type] };
    }

    const { field } = ATTACHMENT_TYPES[type];
    return {
        ...form,
        item_received: form.item_received.filter((item) => item !== type),
        attachments: { ...form.attachments, [field]: [] },
    };
}

/** 1536000 → "1.5 MB". */
export function formatFileSize(bytes) {
    if (!bytes) {
        return '0 KB';
    }
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** Checks of the fields every style shares, as the server makes them. */
function validateHeader(form) {
    const errors = {};

    if (!form.buying_office_id) errors.buying_office_id = ['Select or add a buying office.'];
    if (!form.customer_id) errors.customer_id = ['Select or add a customer.'];
    if (!form.inquiry_date) errors.inquiry_date = ['Inquiry receiving date is required.'];
    if (!form.costing_requested_date) {
        errors.costing_requested_date = ['Enter the buyer deadline.'];
    } else if (form.inquiry_date && form.costing_requested_date < form.inquiry_date) {
        errors.costing_requested_date = ['The buyer deadline cannot be before the inquiry receiving date.'];
    }

    return errors;
}

/** Checks of one style's own fields, keyed under `prefix` ('' or 'styles.N.'). */
function validateStyle(line, prefix = '') {
    const errors = {};

    if (!line.style.trim()) errors[`${prefix}style`] = ['Style is required.'];
    if (!line.item_name.trim()) errors[`${prefix}item_name`] = ['Item name is required.'];
    if (line.item_received.length === 0) errors[`${prefix}item_received`] = ['Select at least one received item.'];
    if (!line.order_qty || !Number.isInteger(Number(line.order_qty)) || Number(line.order_qty) <= 0) {
        errors[`${prefix}order_qty`] = ['Enter a whole quantity greater than 0.'];
    }
    const devSample = String(line.dev_sample_qty ?? '').trim();
    if (devSample === '') {
        errors[`${prefix}dev_sample_qty`] = ['Enter how many pieces the dev sample needs.'];
    } else if (!/^\d+$/.test(devSample) || Number(devSample) < 1) {
        errors[`${prefix}dev_sample_qty`] = ['Enter a whole number of pieces, at least 1.'];
    }

    if (line.composition.trim().length > MAX_COMPOSITION_LENGTH) {
        errors[`${prefix}composition`] = [`Keep the composition to ${MAX_COMPOSITION_LENGTH} characters or fewer.`];
    }
    ['color', 'size'].forEach((field) => {
        if ((line[field] ?? '').trim().length > MAX_COLOR_SIZE_LENGTH) {
            errors[`${prefix}${field}`] = [`Keep the ${field} to ${MAX_COLOR_SIZE_LENGTH} characters or fewer.`];
        }
    });

    return errors;
}

/** New files a line will upload: only those of ticked item types are sent. */
const newFileCount = (line) =>
    line.item_received.reduce((count, type) => count + line.attachments[ATTACHMENT_TYPES[type].field].length, 0);

const tooManyFiles = [`Upload at most ${MAX_FILES_PER_SAVE} files at a time. Save, then add the rest.`];

/** Adds the checks of the styles to `errors`, skipping those marked for deletion; keyed styles.N.field by line. */
function validateLines(form, errors) {
    const kept = form.styles.filter((line) => !line.removed);
    const styleNumbers = new Set();

    if (kept.length === 0) {
        errors.styles = ['Add at least one style.'];
    }

    form.styles.forEach((line, index) => {
        if (line.removed) {
            return;
        }

        const prefix = `styles.${index}.`;
        Object.assign(errors, validateStyle(line, prefix));

        const style = line.style.trim().toLowerCase();
        if (style && styleNumbers.has(style)) {
            errors[`${prefix}style`] = ['This style number is on another line too.'];
        }
        styleNumbers.add(style);
    });

    // PHP takes at most this many files in one request, across all styles.
    if (kept.reduce((count, line) => count + newFileCount(line), 0) > MAX_FILES_PER_SAVE) {
        errors.attachments = tooManyFiles;
    }

    return errors;
}

/** Client-side checks of the create form, in the server's error format: { field: [message] }. */
export const validateNewOrder = (form) => validateLines(form, validateHeader(form));

/** Client-side checks of the edit form; it has a requested date. */
export const validateEditedOrder = (form) => validateLines(form, validateHeader(form));

/**
 * Days from one date ("YYYY-MM-DD") to another: positive when the second is
 * later (a delay), negative when earlier (an advance), 0 the same day; null
 * without both.
 */
export function submissionVariance(requested, submitted) {
    if (!requested || !submitted) {
        return null;
    }

    const start = new Date(`${requested}T00:00:00`);
    const end = new Date(`${submitted}T00:00:00`);
    return Math.round((end.getTime() - start.getTime()) / 86400000);
}

export function describeVariance(days) {
    if (days === null || days === undefined) {
        return { label: 'Not submitted', tone: 'slate' };
    }
    if (days > 0) {
        return { label: `${days} day${days > 1 ? 's' : ''} delay`, tone: 'red' };
    }
    if (days < 0) {
        const advance = Math.abs(days);
        return { label: `${advance} day${advance > 1 ? 's' : ''} advance`, tone: 'emerald' };
    }
    return { label: 'On time', tone: 'blue' };
}

export function VariancePill({ days }) {
    const { label, tone } = describeVariance(days);
    return <StatusPill tone={tone} className="normal-case">{label}</StatusPill>;
}

/** Today on this computer, "YYYY-MM-DD". */
function localToday() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/**
 * Where an order stands against its buyer deadline (the day the buyer wants
 * the costing by, `costing_requested_date`): a countdown until it is
 * approved (due in, due today, overdue), then "Approved". { label, tone, waiting, late }.
 */
export function buyerDeadlineStatus(deadline, approved, today = localToday()) {
    if (approved) {
        return { label: 'Approved', tone: 'emerald', waiting: false, late: false };
    }
    if (!deadline) {
        return { label: 'No deadline', tone: 'slate', waiting: false, late: false };
    }

    const daysLeft = submissionVariance(today, deadline);
    if (daysLeft > 0) {
        return { label: `Due in ${daysLeft} day${daysLeft > 1 ? 's' : ''}`, tone: daysLeft <= 2 ? 'amber' : 'blue', waiting: true, late: false };
    }
    if (daysLeft === 0) {
        return { label: 'Due today', tone: 'amber', waiting: true, late: false };
    }

    const overdue = Math.abs(daysLeft);
    return { label: `${overdue} day${overdue > 1 ? 's' : ''} overdue`, tone: 'red', waiting: true, late: true };
}

/** The buyer deadline's countdown for an order (from the API), as a pill. */
export function BuyerDeadlinePill({ order }) {
    const { label, tone } = buyerDeadlineStatus(order?.costing_requested_date, order?.approval === 'approved');
    return <StatusPill tone={tone} className="normal-case">{label}</StatusPill>;
}

/**
 * Where an order stands, keyed as the Orders page tabs (?status=) are. New
 * orders are in progress: IE, CAD and sample all work on them side by side
 * from the day they are created, while the merchandiser fills in the
 * sourcing. Approval is the end of the process: once all four are done the
 * order is pending approval, and a superior approves it.
 */
export const ORDER_STATUSES = {
    in_progress: { label: 'In progress', tone: 'blue', detail: 'IE, CAD, sample and sourcing in progress side by side' },
    pending: { label: 'Pending approval', tone: 'amber', detail: 'IE, CAD, sample and sourcing done, waiting for a superior' },
    approved: { label: 'Approved', tone: 'emerald', detail: 'Approved by a superior' },
};

/**
 * Each part of an order that comes before its approval and whether it is
 * done, from the order's `ie_authorized`, `cad_complete`, `sample_submitted`
 * (see Order::departmentsDoneExists) and `sourcing_complete` (the
 * merchandiser's sourcing, filled in last).
 */
const DEPARTMENTS = [
    { label: 'IE', field: 'ie_authorized' },
    { label: 'CAD', field: 'cad_complete' },
    { label: 'Sample', field: 'sample_submitted' },
    { label: 'Sourcing', field: 'sourcing_complete' },
];

/** The parts of the order not done yet: ['IE', 'Sourcing'], or [] once all are done. */
export function departmentsWaiting(order) {
    return DEPARTMENTS.filter(({ field }) => !order?.[field]).map(({ label }) => label);
}

/** 'approved', 'pending' (every department done, not approved yet) or 'in_progress'. */
export function orderStatus(order) {
    if (order?.approval === 'approved') {
        return 'approved';
    }

    return departmentsWaiting(order).length === 0 ? 'pending' : 'in_progress';
}

/** The order's status; while in progress, hovering it says which departments are still working on it. */
export function OrderStatusPill({ order }) {
    const status = orderStatus(order);
    const { label, tone } = ORDER_STATUSES[status];
    const title = status === 'in_progress' ? `Waiting for ${departmentsWaiting(order).join(', ')}` : undefined;

    return (
        <span title={title}>
            <StatusPill tone={tone} className="normal-case">
                {label}
            </StatusPill>
        </span>
    );
}

/** "Shifat E Rasul · Style 123 · Jkt — Canary": how order pickers list an order. */
export function orderLabel(order) {
    if (!order) {
        return '';
    }

    const main = [order.customer?.name, order.style ? `Style ${order.style}` : null, order.item_name].filter(Boolean).join(' · ');
    return order.buying_office?.name ? `${main} — ${order.buying_office.name}` : main;
}

/** "2026-12-01" → "01 Dec 2026". */
export function formatOrderDate(value) {
    if (!value) {
        return '—';
    }

    return new Date(`${value}T00:00:00`).toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}
