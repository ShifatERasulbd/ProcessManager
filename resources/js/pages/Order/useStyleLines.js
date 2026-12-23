import { useMemo } from 'react';

import { newStyleLine, toggleItemReceived, withoutStyleErrors } from '@/components/order/orderOptions';
import { withoutError } from '@/lib/form-errors';

/**
 * Handlers for the style lines of an order form (form.styles), as
 * StyleLines takes them. `setForm` and `setErrors` are the page's state
 * setters. Removing a saved style (a line with an id) only marks it, so it
 * can be restored until the form is saved; a new line goes at once. The last
 * line left cannot be removed.
 */
export function useStyleLines(setForm, setErrors) {
    return useMemo(() => {
        const updateLine = (index, change) =>
            setForm((previous) => ({
                ...previous,
                styles: previous.styles.map((line, i) => (i === index ? change(line) : line)),
            }));

        return {
            onChangeLine(index, name, value) {
                updateLine(index, (line) => ({ ...line, [name]: value }));
                setErrors((previous) => {
                    const next = withoutError(previous, `styles.${index}.${name}`);
                    // Files picked or removed may bring the order back under the file limit.
                    if (name === 'attachments') delete next.attachments;
                    return next;
                });
            },

            onToggleItem(index, type) {
                updateLine(index, (line) => toggleItemReceived(line, type));
                setErrors((previous) => withoutError(previous, `styles.${index}.item_received`));
            },

            onAddLine() {
                setForm((previous) => ({ ...previous, styles: [...previous.styles, newStyleLine()] }));
                setErrors((previous) => withoutError(previous, 'styles'));
            },

            // A fresh, empty line right below this one: the errors of later lines would no longer match.
            onInsertLine(index) {
                setForm((previous) => {
                    const styles = [...previous.styles];
                    styles.splice(index + 1, 0, newStyleLine());
                    return { ...previous, styles };
                });
                setErrors(withoutStyleErrors);
            },

            // The copy goes right below the line it copies, so the errors of later lines would no longer match.
            onDuplicateLine(index) {
                setForm((previous) => {
                    const styles = [...previous.styles];
                    styles.splice(index + 1, 0, newStyleLine(previous.styles[index]));
                    return { ...previous, styles };
                });
                setErrors(withoutStyleErrors);
            },

            onRemoveLine(index) {
                setForm((previous) => {
                    const line = previous.styles[index];
                    const kept = previous.styles.filter((item) => !item.removed).length;

                    if (!line || line.removed || kept <= 1) {
                        return previous;
                    }

                    return {
                        ...previous,
                        styles: line.id
                            ? previous.styles.map((item, i) => (i === index ? { ...item, removed: true } : item))
                            : previous.styles.filter((_, i) => i !== index),
                    };
                });
                setErrors(withoutStyleErrors);
            },

            onRestoreLine(index) {
                updateLine(index, (line) => ({ ...line, removed: false }));
                setErrors((previous) => withoutError(previous, 'styles'));
            },
        };
    }, [setForm, setErrors]);
}
