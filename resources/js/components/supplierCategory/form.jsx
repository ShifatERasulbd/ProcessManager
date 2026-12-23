import { Save, Tags, Undo2 } from 'lucide-react';

import { FIELD_INPUT_CLASS, FormActions, FormField, FormSection, PrimaryButton } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/**
 * Create/edit form for a supplier category. `form` is { name }.
 * Pass `onDiscard` (edit page) to show a Discard Changes button; Save and
 * Discard stay disabled until `isDirty`.
 */
export default function SupplierCategoryForm({
    form,
    errors = {},
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
    submitLabel = 'Save',
    submittingLabel = 'Saving...',
    hint,
    note,
}) {
    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={Tags}
                title="Category Details"
                description="The name shown on suppliers and in the supplier form's category list."
            >
                <FormField
                    label="Category Name"
                    htmlFor="supplier-category-name"
                    required
                    hint={hint ?? 'Each name can only be added once.'}
                    error={errors.name?.[0]}
                    className="max-w-md"
                >
                    <Input
                        id="supplier-category-name"
                        name="name"
                        value={form.name}
                        onChange={(event) => onChange('name', event.target.value)}
                        placeholder="e.g. Trims & Accessories"
                        maxLength={100}
                        aria-invalid={Boolean(errors.name)}
                        className={FIELD_INPUT_CLASS}
                        disabled={isSubmitting}
                        autoFocus
                    />
                </FormField>
            </FormSection>

            <FormActions
                note={
                    note || (
                        <>
                            <span className="text-red-500">*</span> Required fields
                        </>
                    )
                }
            >
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                {onDiscard && (
                    <Button
                        type="button"
                        variant="outline"
                        className="h-10 rounded-xl"
                        onClick={onDiscard}
                        disabled={isSubmitting || !isDirty}
                    >
                        <Undo2 /> Discard Changes
                    </Button>
                )}
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    <Save /> {isSubmitting ? submittingLabel : submitLabel}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
