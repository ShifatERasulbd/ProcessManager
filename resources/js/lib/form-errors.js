/** Laravel reports array errors as "key" or "key.0"; this returns the first message for either. */
export function firstError(errors, key) {
    if (errors?.[key]?.[0]) {
        return errors[key][0];
    }

    const nested = Object.entries(errors || {}).find(([name]) => name.startsWith(`${key}.`));
    return nested?.[1]?.[0];
}

/** Brings the form's first field with an error into view, once it has rendered. */
export function scrollToFirstError() {
    requestAnimationFrame(() => {
        document
            .querySelector('form [aria-invalid="true"], form [data-form-error]')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
}

/** Returns a copy of `errors` without `key` and its "key.N" entries. */
export function withoutError(errors, key) {
    const next = { ...errors };
    Object.keys(next).forEach((name) => {
        if (name === key || name.startsWith(`${key}.`)) {
            delete next[name];
        }
    });
    return next;
}
