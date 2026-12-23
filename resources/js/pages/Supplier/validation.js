// Quick checks before sending; the server does the full validation.
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_PATTERN = /^\+?[0-9][0-9\s().\-/]*$/;

export const SUPPLIER_FIELDS = ['name', 'supplier_category_id', 'contact_person', 'email', 'phone', 'address'];

export const EMPTY_SUPPLIER = { name: '', supplier_category_id: '', contact_person: '', email: '', phone: '', address: '' };

/**
 * The form values for a saved supplier, all strings (the category id too, as
 * the select gives it): missing fields become empty strings.
 */
export function toSupplierForm(supplier) {
    return Object.fromEntries(SUPPLIER_FIELDS.map((field) => [field, String(supplier?.[field] ?? '')]));
}

/** The form values ready to send: surrounding spaces removed, and the category id a number or null. */
export function trimSupplierForm(form) {
    const fields = Object.fromEntries(SUPPLIER_FIELDS.map((field) => [field, String(form[field] ?? '').trim()]));

    return { ...fields, supplier_category_id: fields.supplier_category_id ? Number(fields.supplier_category_id) : null };
}

/** Errors in Laravel's shape ({ field: [message] }); empty when the form looks valid. */
export function validateSupplier(fields) {
    const errors = {};

    if (!fields.name) {
        errors.name = ['The supplier name is required.'];
    }

    if (fields.email && !EMAIL_PATTERN.test(fields.email)) {
        errors.email = ['Enter a valid email address.'];
    }

    if (fields.phone && !PHONE_PATTERN.test(fields.phone)) {
        errors.phone = ['Enter a valid phone number, using digits, spaces, +, -, ( and ) only.'];
    }

    return errors;
}
