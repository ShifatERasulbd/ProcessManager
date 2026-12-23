import { Copy, Plus, Trash2, Undo2 } from 'lucide-react';

import { FIELD_INPUT_CLASS, FormCheckbox, FormField, StatusPill } from '@/components/layout/page';
import CompositionField from '@/components/order/compositionField';
import OrderAttachments from '@/components/order/orderAttachments';
import { ITEM_TYPES, OrderStatusPill } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

/** This line's errors with the "styles.N." taken off their keys, as the field components expect them. */
function errorsOfLine(errors, index) {
    const prefix = `styles.${index}.`;

    return Object.fromEntries(
        Object.entries(errors)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, messages]) => [key.slice(prefix.length), messages]),
    );
}

/**
 * The styles of an order, one card each: style number, item name, item
 * received with its files, colors, sizes, quantity, dev sample requirement
 * and composition. The page owns the
 * lines and changes them with the handlers of useStyleLines:
 * onChangeLine(index, name, value), onToggleItem(index, type), onAddLine(),
 * onInsertLine(index) (a fresh line below that one), onDuplicateLine(index),
 * onRemoveLine(index) and onRestoreLine(index). The last line left cannot be
 * removed.
 *
 * When editing, `savedStyles` holds the saved orders by id: a line with an
 * id shows its approval status and saved files, and removing it only marks
 * it for deletion (canRemoveSaved: the user may delete orders). A line
 * without one is tagged New.
 */
export default function StyleLines({
    lines,
    errors = {},
    editing = false,
    savedStyles = {},
    canRemoveSaved = true,
    onChangeLine,
    onToggleItem,
    onAddLine,
    onInsertLine,
    onDuplicateLine,
    onRemoveLine,
    onRestoreLine,
    disabled = false,
}) {
    const keptCount = lines.filter((line) => !line.removed).length;

    return (
        <div className="space-y-4">
            {lines.map((line, index) =>
                line.removed ? (
                    <RemovedStyleLine
                        key={line.key}
                        line={line}
                        index={index}
                        onRestore={() => onRestoreLine(index)}
                        disabled={disabled}
                    />
                ) : (
                    <StyleLine
                        key={line.key}
                        line={line}
                        index={index}
                        errors={errorsOfLine(errors, index)}
                        editing={editing}
                        saved={line.id ? savedStyles[line.id] : null}
                        removeBlocked={
                            keptCount <= 1
                                ? 'An order needs at least one style'
                                : line.id && !canRemoveSaved
                                    ? 'You do not have permission to delete styles'
                                    : null
                        }
                        onChange={(name, value) => onChangeLine(index, name, value)}
                        onToggleItem={(type) => onToggleItem(index, type)}
                        onAdd={() => onInsertLine(index)}
                        onDuplicate={() => onDuplicateLine(index)}
                        onRemove={() => onRemoveLine(index)}
                        disabled={disabled}
                    />
                ),
            )}

            {errors.styles?.[0] && <p data-form-error className="text-xs text-red-500">{errors.styles[0]}</p>}

            <button
                type="button"
                onClick={onAddLine}
                disabled={disabled}
                className="flex w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-blue-200 bg-blue-50/40 px-4 py-3 text-sm font-medium text-blue-700 transition hover:border-blue-300 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-60"
            >
                <Plus className="h-4 w-4" /> Add another style
            </button>
        </div>
    );
}

const lineTitle = (line, index) => (line.style.trim() ? `Style ${line.style.trim()}` : `Style ${index + 1}`);

/** A saved style marked for deletion: one bar, with Undo. */
function RemovedStyleLine({ line, index, onRestore, disabled }) {
    const title = lineTitle(line, index);

    return (
        <section
            aria-label={`${title}, to be deleted`}
            className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-dashed border-red-200 bg-red-50/50 px-4 py-2.5"
        >
            <div className="flex min-w-0 items-center gap-2.5">
                <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-semibold text-red-600">
                    {index + 1}
                </span>
                <span className="truncate text-sm font-semibold text-slate-500 line-through">{title}</span>
                <span className="text-xs text-red-600">Will be deleted when you update the order.</span>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                className="h-8 rounded-lg"
                onClick={onRestore}
                disabled={disabled}
            >
                <Undo2 className="h-4 w-4" /> Undo
            </Button>
        </section>
    );
}

function StyleLine({ line, index, errors, editing, saved, removeBlocked, onChange, onToggleItem, onAdd, onDuplicate, onRemove, disabled }) {
    const id = (name) => `order-styles-${line.key}-${name}`;
    const errorFor = (name) => errors[name]?.[0];
    const title = lineTitle(line, index);

    const textInput = (name, { type = 'text', placeholder, min, maxLength } = {}) => (
        <Input
            id={id(name)}
            type={type}
            min={min}
            maxLength={maxLength}
            value={line[name] || ''}
            onChange={(event) => onChange(name, event.target.value)}
            placeholder={placeholder}
            aria-invalid={Boolean(errorFor(name))}
            className={FIELD_INPUT_CLASS}
            disabled={disabled}
        />
    );

    return (
        <section aria-label={title} className="rounded-2xl border border-slate-200 bg-slate-50/50">
            <div className="flex items-center justify-between gap-3 border-b border-slate-200/70 px-4 py-2.5">
                <div className="flex min-w-0 items-center gap-2.5">
                    <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-semibold text-white">
                        {index + 1}
                    </span>
                    <span className="truncate text-sm font-semibold text-slate-900">{title}</span>
                    {line.item_name.trim() && <span className="hidden truncate text-xs text-slate-500 sm:inline">· {line.item_name.trim()}</span>}
                    {saved && (
                        <span className="shrink-0">
                            <OrderStatusPill order={saved} />
                        </span>
                    )}
                    {editing && !line.id && (
                        <span className="shrink-0" title="Saved as a new style when you update the order, starting at IE">
                            <StatusPill tone="blue" className="normal-case">New</StatusPill>
                        </span>
                    )}
                </div>
                <div className="flex shrink-0 items-center gap-1">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-8 rounded-lg px-2 text-blue-700 hover:bg-blue-50 hover:text-blue-800"
                        onClick={onAdd}
                        disabled={disabled}
                        title="Add a new, empty style below this one"
                        aria-label={`Add a new style after ${title}`}
                    >
                        <Plus className="h-4 w-4" /> <span className="hidden sm:inline">Add</span>
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-8 rounded-lg px-2 text-slate-600 hover:bg-blue-50 hover:text-blue-700"
                        onClick={onDuplicate}
                        disabled={disabled}
                        title="Add a style with the same item name, items, colors, sizes, quantity, dev sample requirement and composition"
                    >
                        <Copy className="h-4 w-4" /> <span className="hidden sm:inline">Duplicate</span>
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-8 rounded-lg px-2 text-slate-500 hover:bg-red-50 hover:text-red-600"
                        onClick={onRemove}
                        disabled={disabled || Boolean(removeBlocked)}
                        title={removeBlocked ?? (line.id ? 'Delete this style when you update the order' : 'Remove this style')}
                        aria-label={`Remove ${title}`}
                    >
                        <Trash2 className="h-4 w-4" /> <span className="hidden sm:inline">Remove</span>
                    </Button>
                </div>
            </div>

            <div className="grid grid-cols-1 gap-6 p-4 md:grid-cols-2 lg:grid-cols-4">
                <FormField label="Style" htmlFor={id('style')} required error={errorFor('style')}>
                    {textInput('style', { placeholder: 'e.g. 160', maxLength: 100 })}
                </FormField>

                <FormField label="Item Name" htmlFor={id('item_name')} required error={errorFor('item_name')}>
                    {textInput('item_name', { placeholder: 'e.g. Jkt', maxLength: 255 })}
                </FormField>

                <FormField label="Order Qty / MOQ" htmlFor={id('order_qty')} required error={errorFor('order_qty')}>
                    {textInput('order_qty', { type: 'number', min: 1, placeholder: 'e.g. 5000' })}
                </FormField>

                <FormField
                    label="Dev Sample Requirement (Pcs)"
                    htmlFor={id('dev_sample_qty')}
                    required
                    hint="How many pieces the dev sample needs."
                    error={errorFor('dev_sample_qty')}
                >
                    {textInput('dev_sample_qty', { type: 'number', min: 1, placeholder: 'e.g. 12' })}
                </FormField>

                <FormField
                    label="Item Received"
                    required
                    hint="Tick everything the buyer sent for this style, then attach the files below."
                    error={firstError(errors, 'item_received')}
                    className="md:col-span-2 lg:col-span-2"
                >
                    <div className="flex min-h-10 flex-wrap items-center gap-2">
                        {ITEM_TYPES.map((type) => {
                            const checked = line.item_received.includes(type);

                            return (
                                <label
                                    key={type}
                                    className={cn(
                                        'flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition',
                                        checked
                                            ? 'border-blue-200 bg-blue-50 text-blue-700'
                                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300',
                                    )}
                                >
                                    <FormCheckbox checked={checked} disabled={disabled} onCheckedChange={() => onToggleItem(type)} />
                                    {type}
                                </label>
                            );
                        })}
                    </div>
                </FormField>

                <FormField label="Color" htmlFor={id('color')} hint="Optional. Separate several with commas." error={errorFor('color')}>
                    {textInput('color', { placeholder: 'e.g. Black, Navy, Olive', maxLength: 255 })}
                </FormField>

                <FormField label="Size" htmlFor={id('size')} hint="Optional. Separate several with commas." error={errorFor('size')}>
                    {textInput('size', { placeholder: 'e.g. S, M, L, XL', maxLength: 255 })}
                </FormField>

                <OrderAttachments
                    className="md:col-span-2 lg:col-span-4"
                    itemReceived={line.item_received}
                    newFiles={line.attachments}
                    savedAttachments={saved?.attachments}
                    removedIds={line.remove_attachment_ids}
                    errors={errors}
                    onChange={onChange}
                    disabled={disabled}
                />

                <CompositionField
                    id={id('composition')}
                    value={line.composition}
                    onChange={(value) => onChange('composition', value)}
                    error={errorFor('composition')}
                    disabled={disabled}
                    className="md:col-span-2 lg:col-span-4"
                />
            </div>
        </section>
    );
}
