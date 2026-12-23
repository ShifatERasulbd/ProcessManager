import { CircleCheck, Factory, Save, Undo2 } from 'lucide-react';

import CreatableSelect from '@/components/creatable-select';
import { FIELD_INPUT_CLASS, FormActions, FormField, FormSection, PrimaryButton, StatusPill } from '@/components/layout/page';
import { SOURCING_FIELDS, SOURCING_GROUPS, SOURCING_PRICES } from '@/components/order/sourcingOptions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * The sourcing of every style of an order: for each, the fabric mill, down
 * and zipper suppliers picked from their lists, the price of each, and the
 * submitted FOB price (yellow, as on the costing sheet). The
 * page owns the state: `form` is { [styleId]: values } (see sourcingForm),
 * onChange(styleId, field, value) changes one value. `errors` are keyed as
 * the server's, "styles.N.field", N being the style's place in `styles`.
 * `options` is what /api/orders/sourcing-options returns; `onCreate` holds,
 * by group key, a function adding a name to that list (left out without the
 * permission). `isNew`: the order was just created, so Cancel reads "Skip
 * for now".
 */
export default function SourcingForm({
    styles,
    form,
    options,
    errors = {},
    onChange,
    onCreate = {},
    onSubmit,
    onDiscard,
    onCancel,
    isDirty = true,
    isNew = false,
    isSubmitting = false,
}) {
    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            {styles.map((style, index) => (
                <StyleSourcing
                    key={style.id}
                    style={style}
                    values={form[style.id]}
                    options={options}
                    errorFor={(field) => errors[`styles.${index}.${field}`]?.[0]}
                    onChange={(field, value) => onChange(style.id, field, value)}
                    onCreate={onCreate}
                    disabled={isSubmitting}
                />
            ))}

            <FormActions note="Prices are in US dollars, up to 4 decimals. Leave anything not known yet empty and fill it in later.">
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    {isNew ? 'Skip for now' : 'Cancel'}
                </Button>
                {!isNew && (
                    <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onDiscard} disabled={isSubmitting || !isDirty}>
                        <Undo2 /> Discard
                    </Button>
                )}
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    <Save /> {isSubmitting ? 'Saving...' : 'Save Sourcing'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}

function StyleSourcing({ style, values, options, errorFor, onChange, onCreate, disabled }) {
    const filled = SOURCING_FIELDS.filter((field) => values[field].trim() !== '').length;

    return (
        <FormSection
            icon={Factory}
            title={`Style ${style.style} · ${style.item_name}`}
            description={`${style.customer?.name ?? ''} · Qty ${Number(style.order_qty).toLocaleString()}`}
            actions={
                <StatusPill tone={filled === SOURCING_FIELDS.length ? 'emerald' : filled > 0 ? 'amber' : 'slate'} className="normal-case">
                    {filled} of {SOURCING_FIELDS.length} filled
                </StatusPill>
            }
        >
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                {SOURCING_GROUPS.map((group) => (
                    <SourcingGroup
                        key={group.key}
                        group={group}
                        styleId={style.id}
                        saved={style[group.relation]}
                        values={values}
                        list={options[group.optionsKey] ?? []}
                        errorFor={errorFor}
                        onChange={onChange}
                        onCreate={onCreate[group.key]}
                        disabled={disabled}
                    />
                ))}
            </div>

            <div className="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
                {SOURCING_PRICES.map((price) => (
                    <SourcingPrice key={price.key} price={price} styleId={style.id} values={values} errorFor={errorFor} onChange={onChange} disabled={disabled} />
                ))}
            </div>
        </FormSection>
    );
}

/** A yellow column of the costing sheet: a price alone, such as the submitted FOB price. */
function SourcingPrice({ price, styleId, values, errorFor, onChange, disabled }) {
    const { priceField } = price;
    const priceId = `sourcing-${styleId}-${priceField}`;

    return (
        <div className="space-y-4 rounded-xl bg-amber-50/70 p-4 ring-1 ring-inset ring-amber-500/20">
            <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-amber-700 uppercase">
                {price.title}
                {values[priceField].trim() !== '' && <CircleCheck className="h-3.5 w-3.5" aria-label="Filled" />}
            </p>
            <FormField label={price.priceLabel} htmlFor={priceId} hint={price.hint} error={errorFor(priceField)}>
                <PriceInput id={priceId} name={priceField} value={values[priceField]} onChange={(value) => onChange(priceField, value)} invalid={Boolean(errorFor(priceField))} disabled={disabled} />
            </FormField>
        </div>
    );
}

/** A price in US dollars, typed as text so "2." can be on its way to "2.35". */
function PriceInput({ id, name, value, onChange, invalid, disabled }) {
    return (
        <div className="relative">
            <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-slate-400">$</span>
            <Input
                id={id}
                name={name}
                type="text"
                inputMode="decimal"
                autoComplete="off"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder="0.00"
                aria-invalid={invalid}
                className={cn(FIELD_INPUT_CLASS, 'pl-7 tabular-nums')}
                disabled={disabled}
            />
        </div>
    );
}

/** One green column pair of the costing sheet: a name from its list and its price. */
function SourcingGroup({ group, styleId, saved, values, list, errorFor, onChange, onCreate, disabled }) {
    const { idField, priceField } = group;
    const selectId = `sourcing-${styleId}-${idField}`;
    const priceId = `sourcing-${styleId}-${priceField}`;
    const value = values[idField];
    const complete = value !== '' && values[priceField].trim() !== '';
    // The saved name stays pickable when it is no longer in the list (a supplier moved to another category, say).
    const choices = saved && !list.some((option) => option.id === saved.id) ? [...list, saved] : list;
    const listName = group.category ? `suppliers in the “${group.category}” category` : 'fabric mills';
    const addPage = group.category ? 'Supplier' : 'Fabric Mill';

    return (
        <div className="space-y-4 rounded-xl bg-emerald-50/50 p-4 ring-1 ring-inset ring-emerald-600/10">
            <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-emerald-700 uppercase">
                {group.title}
                {complete && <CircleCheck className="h-3.5 w-3.5" aria-label="Filled" />}
            </p>

            <div className="min-w-0">
                <div className="mb-2 flex items-center justify-between gap-2">
                    <label htmlFor={selectId} className="text-[13px] font-medium text-slate-700">
                        {group.nameLabel}
                    </label>
                    {value !== '' && (
                        <button
                            type="button"
                            className="text-xs font-medium text-slate-500 hover:text-red-600 disabled:opacity-50"
                            onClick={() => onChange(idField, '')}
                            disabled={disabled}
                        >
                            Clear
                        </button>
                    )}
                </div>
                <CreatableSelect
                    id={selectId}
                    value={value}
                    options={choices}
                    onChange={(id) => onChange(idField, id)}
                    onCreate={onCreate}
                    placeholder={`Select ${group.noun}`}
                    searchPlaceholder={onCreate ? 'Search or type a new name' : 'Search'}
                    emptyText={onCreate ? `No ${listName} yet. Type a name to add it.` : `No ${listName} yet. Add them on the ${addPage} page.`}
                    footerHint={`Lists the ${listName}.`}
                    noun={group.noun}
                    maxLength={255}
                    invalid={Boolean(errorFor(idField))}
                    disabled={disabled}
                />
                {errorFor(idField) && <p className="mt-1.5 text-xs text-red-500">{errorFor(idField)}</p>}
            </div>

            <FormField label={group.priceLabel} htmlFor={priceId} error={errorFor(priceField)}>
                <PriceInput id={priceId} name={priceField} value={values[priceField]} onChange={(next) => onChange(priceField, next)} invalid={Boolean(errorFor(priceField))} disabled={disabled} />
            </FormField>
        </div>
    );
}
