import { FormField } from '@/components/layout/page';
import { MAX_COMPOSITION_LENGTH } from '@/components/order/orderOptions';

const TEXTAREA_CLASS =
    'flex min-h-20 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 shadow-xs transition-colors ' +
    'placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 ' +
    'focus-visible:ring-blue-500/20 aria-invalid:border-red-300 aria-invalid:focus-visible:ring-red-500/20 disabled:cursor-not-allowed disabled:opacity-50';

/** The style's fabric composition, typed as the buyer gave it. Optional. */
export default function CompositionField({ id, value = '', onChange, error, disabled = false, className }) {
    return (
        <FormField
            label="Composition"
            htmlFor={id}
            hint="Optional. Type it as the buyer gave it."
            error={error}
            className={className}
        >
            <textarea
                id={id}
                rows={2}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder="e.g. Shell: 100% Nylon, Filling: 90% duck down 10% feather"
                maxLength={MAX_COMPOSITION_LENGTH}
                aria-invalid={Boolean(error)}
                className={TEXTAREA_CLASS}
                disabled={disabled}
            />
        </FormField>
    );
}
