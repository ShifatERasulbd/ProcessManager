/*
 * Fills in the {placeholders} of the email text the Super Admin writes on the
 * Email Templates page, as the server does (App\Services\EmailTemplates\
 * EmailTemplates::render()): in one pass, leaving a placeholder without a
 * value as it is written.
 */

export function fillPlaceholders(text, values) {
    return String(text ?? '').replace(/\{([a-z_]+)\}/g, (match, name) =>
        Object.prototype.hasOwnProperty.call(values, name) ? String(values[name] ?? '') : match,
    );
}

/** A message: an empty value on a line of its own leaves no gap of empty lines. */
export function fillMessage(text, values) {
    return fillPlaceholders(String(text ?? '').replace(/\r\n/g, '\n'), values)
        .replace(/\n[ \t]*(?:\n[ \t]*){2,}/g, '\n\n')
        .trim();
}

/** A subject or other one-line text. */
export function fillLine(text, values) {
    return fillPlaceholders(text, values).replace(/\s+/g, ' ').trim();
}
