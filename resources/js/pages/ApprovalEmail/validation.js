// A quick check before sending; the server does the full validation.
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** The error message for `email`, or null when it looks valid. */
export function emailError(email) {
    if (!email) {
        return 'The email address is required.';
    }

    if (!EMAIL_PATTERN.test(email)) {
        return 'Enter a valid email address.';
    }

    return null;
}
