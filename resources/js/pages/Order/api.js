import { ATTACHMENT_TYPES } from '@/components/order/orderOptions';

async function ensureCsrfCookie() {
    await fetch('/sanctum/csrf-cookie', {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
}

async function requestJson(url, options = {}) {
    // The browser sets the multipart Content-Type (with its boundary) for FormData.
    const isFormData = options.body instanceof FormData;

    const response = await fetch(url, {
        credentials: 'include',
        headers: {
            Accept: 'application/json',
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
        ...options,
    });

    const contentType = response.headers.get('content-type') || '';
    const payload = contentType.includes('application/json') ? await response.json() : null;

    if (!response.ok) {
        const message = payload?.message || 'Request failed';
        const error = new Error(message);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload;
}

/** Appends one style's fields under `prefix` ('' or 'styles[N]'), as the API takes them. */
function appendStyle(data, line, prefix) {
    const key = (name) => (prefix ? `${prefix}[${name}]` : name);

    data.append(key('style'), line.style.trim());
    data.append(key('item_name'), line.item_name.trim());
    line.item_received.forEach((type) => data.append(`${key('item_received')}[]`, type));
    data.append(key('order_qty'), line.order_qty ?? '');
    data.append(key('dev_sample_qty'), String(line.dev_sample_qty ?? '').trim());
    // Sent empty, each is saved as none (and an edit clears it).
    data.append(key('color'), (line.color ?? '').trim());
    data.append(key('size'), (line.size ?? '').trim());
    data.append(key('composition'), line.composition.trim());

    line.item_received.forEach((type) => {
        const { field } = ATTACHMENT_TYPES[type];
        line.attachments[field].forEach((file) => data.append(`${key('attachments')}[${field}][]`, file, file.name));
    });
}

/** The fields every style shares; the buyer deadline goes as costing_requested_date. */
function appendHeader(data, form) {
    const add = (key, value) => data.append(key, value ?? '');

    add('buying_office_id', form.buying_office_id);
    add('customer_id', form.customer_id);
    add('inquiry_date', form.inquiry_date);
    add('costing_requested_date', form.costing_requested_date);
}

/**
 * Create form state to the multipart body: the shared fields, then each
 * style as styles[N][field]. Empty values are sent as "" (Laravel reads them
 * as null). New files go only for ticked item types, as
 * styles[N][attachments][field][].
 */
export function toNewOrderFormData(form) {
    const data = new FormData();

    appendHeader(data, form);
    form.styles.forEach((line, index) => appendStyle(data, line, `styles[${index}]`));

    return data;
}

/**
 * Edit form state to the multipart body PUT /api/orders/{id}/styles takes:
 * the shared fields, then the styles to keep as styles[N] (with their id
 * when saved, and the saved files to delete), then the saved styles to
 * delete as remove_ids[]. Styles marked for deletion are left out of
 * styles, so N counts only the kept ones (see editOrder's error mapping).
 */
export function toEditedOrderFormData(form) {
    const data = new FormData();

    appendHeader(data, form);
    form.styles
        .filter((line) => !line.removed)
        .forEach((line, index) => {
            const prefix = `styles[${index}]`;
            if (line.id) {
                data.append(`${prefix}[id]`, line.id);
            }
            appendStyle(data, line, prefix);
            (line.remove_attachment_ids ?? []).forEach((id) => data.append(`${prefix}[remove_attachment_ids][]`, id));
        });
    form.styles.filter((line) => line.removed && line.id).forEach((line) => data.append('remove_ids[]', line.id));

    return data;
}

/** `approval`: 'approved' or 'unapproved' to narrow the list; omit it for every order. */
export async function fetchOrders(approval) {
    const query = approval ? `?${new URLSearchParams({ approval })}` : '';
    const payload = await requestJson(`/api/orders${query}`);
    return Array.isArray(payload) ? payload : [];
}

export async function fetchOrder(id) {
    return requestJson(`/api/orders/${id}`);
}

/**
 * Everything about one order for its details page: { order, approved,
 * can_read_ie_technical, ie_technical, ie_default_deadline_days }.
 */
export async function fetchOrderDetails(id) {
    return requestJson(`/api/orders/${id}/details`);
}

/** `formData` from toNewOrderFormData. Resolves to { orders }, one per style. */
export async function createOrder(formData) {
    await ensureCsrfCookie();
    return requestJson('/api/orders', {
        method: 'POST',
        body: formData,
    });
}

/** Every style of the order, in the order they were entered (one, for an order saved before styles were linked). */
export async function fetchOrderStyles(id) {
    const payload = await requestJson(`/api/orders/${id}/styles`);
    return Array.isArray(payload?.styles) ? payload.styles : [];
}

/**
 * `formData` from toEditedOrderFormData. Resolves to { styles }, as they now
 * are. PHP only reads files from POST, so the PUT goes as _method.
 */
export async function updateOrderStyles(id, formData) {
    await ensureCsrfCookie();
    formData.append('_method', 'PUT');
    return requestJson(`/api/orders/${id}/styles`, {
        method: 'POST',
        body: formData,
    });
}

/**
 * What the sourcing form picks from: { fabric_mills, down_suppliers,
 * zipper_suppliers } (each [{ id, name }]), and { down_category_id,
 * zipper_category_id } for a supplier added from the form (null while
 * there is no such category).
 */
export async function fetchSourcingOptions() {
    return requestJson('/api/orders/sourcing-options');
}

/**
 * Saves the sourcing of the order's styles: `styles` is [{ id, fabric_mill_id,
 * fabric_price, down_supplier_id, down_price, zipper_supplier_id,
 * zipper_price }], null for none. Resolves to { styles }, as they now are.
 */
export async function updateOrderSourcing(id, styles) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${id}/sourcing`, {
        method: 'PUT',
        body: JSON.stringify({ styles }),
    });
}

/**
 * Saves the order's costing: { freight_cost, duty_cost, other_costs: [{ label,
 * amount }] }, null for none. Resolves to the order as it now is.
 */
export async function updateOrderCosting(id, costing) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${id}/costing`, {
        method: 'PUT',
        body: JSON.stringify(costing),
    });
}

/** Moves the order to the approved list. */
export async function approveOrder(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${id}/approve`, {
        method: 'PATCH',
    });
}

/**
 * The emails this order was sent to suppliers in, newest first, as
 * { emails, from: { name, email }, always_bcc: [addresses] }.
 */
export async function fetchSupplierEmails(id) {
    return requestJson(`/api/orders/${id}/supplier-emails`);
}

/**
 * Emails an approved order. `fields` is { to: [emails], cc: [emails],
 * separately, attachment_ids: [order file ids], files: [File], subject,
 * message }. Sent as multipart, for the uploaded files. Resolves to
 * { emails }: the saved emails for the Sent folder, each sent or failed.
 */
export async function sendOrderToSuppliers(id, fields) {
    await ensureCsrfCookie();

    const data = new FormData();
    (fields.to ?? []).forEach((email) => data.append('to[]', email));
    (fields.cc ?? []).forEach((email) => data.append('cc[]', email));
    (fields.bcc ?? []).forEach((email) => data.append('bcc[]', email));
    data.append('separately', fields.separately ? '1' : '0');
    data.append('subject', fields.subject);
    data.append('message', fields.message);
    // Other styles of the order that the email covers.
    (fields.order_ids ?? []).forEach((orderId) => data.append('order_ids[]', orderId));
    (fields.attachment_ids ?? []).forEach((fileId) => data.append('attachment_ids[]', fileId));
    (fields.files ?? []).forEach((file) => data.append('files[]', file));

    return requestJson(`/api/orders/${id}/supplier-emails`, {
        method: 'POST',
        body: data,
    });
}

/** Replies to this order's supplier emails, newest first: { replies }. */
export async function fetchSupplierReplies(id) {
    return requestJson(`/api/orders/${id}/supplier-replies`);
}

/**
 * Reads new replies from the company mailbox (the server does this at most
 * every 30 seconds), then lists this order's: { replies, error }. `error` says
 * why the mailbox could not be read; the replies saved so far still come back.
 */
export async function checkSupplierReplies(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${id}/supplier-replies/check`, { method: 'POST' });
}

export async function markSupplierReplyRead(orderId, replyId) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${orderId}/supplier-replies/${replyId}/read`, { method: 'PATCH' });
}

/** Downloads a file that came with a reply. */
export function supplierReplyFileUrl(orderId, replyId, index) {
    return `/api/orders/${orderId}/supplier-replies/${replyId}/attachments/${index}`;
}

export async function deleteOrder(id) {
    await ensureCsrfCookie();
    return requestJson(`/api/orders/${id}`, {
        method: 'DELETE',
    });
}
