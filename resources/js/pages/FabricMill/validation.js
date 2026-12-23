// Quick checks before sending; the server does the full validation.
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_PATTERN = /^\+?[0-9][0-9\s().\-/]*$/;

export const FABRIC_MILL_FIELDS = ['name', 'contact_person', 'email', 'phone', 'address'];

export const EMPTY_FABRIC_MILL = { name: '', contact_person: '', email: '', phone: '', address: '' };

/** The form values for a saved fabric mill: missing fields become empty strings. */
export function toFabricMillForm(mill) {
    return Object.fromEntries(FABRIC_MILL_FIELDS.map((field) => [field, mill?.[field] ?? '']));
}

/** The form values with surrounding spaces removed, ready to send. */
export function trimFabricMillForm(form) {
    return Object.fromEntries(FABRIC_MILL_FIELDS.map((field) => [field, (form[field] ?? '').trim()]));
}

/** Errors in Laravel's shape ({ field: [message] }); empty when the form looks valid. */
export function validateFabricMill(fields) {
    const errors = {};

    if (!fields.name) {
        errors.name = ['The fabric mill name is required.'];
    }

    if (fields.email && !EMAIL_PATTERN.test(fields.email)) {
        errors.email = ['Enter a valid email address.'];
    }

    if (fields.phone && !PHONE_PATTERN.test(fields.phone)) {
        errors.phone = ['Enter a valid phone number, using digits, spaces, +, -, ( and ) only.'];
    }

    return errors;
}
