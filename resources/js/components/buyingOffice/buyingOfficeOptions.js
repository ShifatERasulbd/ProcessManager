// Quick checks before sending; the server does the full validation.
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_PATTERN = /^\+?[0-9][0-9\s().\-/]*$/;

/** What a buying office has: its name (required), the person to contact there (with their designation), and its address. */
export const BUYING_OFFICE_FIELDS = ['name', 'contact_person', 'contact_designation', 'email', 'phone', 'address'];

export const EMPTY_BUYING_OFFICE = Object.fromEntries(BUYING_OFFICE_FIELDS.map((field) => [field, '']));

/** The form values for a saved buying office, all strings: missing fields become empty strings. */
export function toBuyingOfficeForm(buyingOffice) {
    return Object.fromEntries(BUYING_OFFICE_FIELDS.map((field) => [field, String(buyingOffice?.[field] ?? '')]));
}

/** The form values ready to send, surrounding spaces removed. */
export function trimBuyingOfficeForm(form) {
    return Object.fromEntries(BUYING_OFFICE_FIELDS.map((field) => [field, String(form[field] ?? '').trim()]));
}

/** Errors in Laravel's shape ({ field: [message] }); empty when the form looks valid. */
export function validateBuyingOffice(fields) {
    const errors = {};

    if (!fields.name) {
        errors.name = ['The buying office name is required.'];
    }

    if (fields.email && !EMAIL_PATTERN.test(fields.email)) {
        errors.email = ['Enter a valid email address.'];
    }

    if (fields.phone && !PHONE_PATTERN.test(fields.phone)) {
        errors.phone = ['Enter a valid phone number, using digits, spaces, +, -, ( and ) only.'];
    }

    return errors;
}
