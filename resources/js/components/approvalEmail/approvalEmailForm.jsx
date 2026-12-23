import { MailPlus, Pencil, Plus, Save, Undo2 } from 'lucide-react';

import { formatAddedOn } from '@/components/approvalEmail/table';
import CreatableSelect from '@/components/creatable-select';
import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    PrimaryButton,
    StatusPill,
} from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

/**
 * Create/edit form for an approval email. `form` is { email }.
 * mode "create": a blank form for a new email.
 * mode "edit": pass the saved `approvalEmail` and `onDiscard`. The saved record is
 * shown above the field, and Update and Discard stay disabled until `isDirty`.
 *
 * `superiors` ([{ id, name, email }], the users with the Superior role) fill the "Superior" picker: choosing one
 * puts their email in the Email Address field. The picker keeps no value of its
 * own; it shows whichever superior has the email in the field, so typing a
 * different email clears it.
 */
export default function ApprovalEmailForm({
    mode = 'create',
    approvalEmail = null,
    form,
    errors = {},
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
    superiors = [],
    superiorsLoading = false,
    superiorsError = '',
}) {
    const isCreate = mode === 'create';

    const typedEmail = form.email.trim().toLowerCase();
    const selectedSuperior = superiors.find((superior) => superior.email.toLowerCase() === typedEmail);
    // The name alone can repeat, so the email is shown, and searched, with it.
    const superiorOptions = superiors.map((superior) => ({ id: superior.id, name: `${superior.name} (${superior.email})` }));

    const chooseSuperior = (id) => {
        const superior = superiors.find((entry) => String(entry.id) === id);
        if (superior) {
            onChange('email', superior.email.toLowerCase());
        }
    };

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={isCreate ? MailPlus : Pencil}
                title={isCreate ? 'New Approval Email' : 'Edit Approval Email'}
                description={
                    isCreate
                        ? 'Add an email address that should receive approval requests.'
                        : 'Change the email address that receives approval requests.'
                }
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                {!isCreate && approvalEmail && (
                    <dl className="mb-6 grid grid-cols-1 gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100 sm:grid-cols-2">
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Saved email</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">{approvalEmail.email}</dd>
                        </div>
                        <div className="min-w-0">
                            <dt className="text-xs text-slate-500">Added</dt>
                            <dd className="mt-1 truncate text-sm font-semibold text-slate-800">
                                {formatAddedOn(approvalEmail.created_at)}
                                {approvalEmail.creator?.name && (
                                    <span className="font-normal text-slate-500"> by {approvalEmail.creator.name}</span>
                                )}
                            </dd>
                        </div>
                    </dl>
                )}

                <FormField
                    label="Superior"
                    htmlFor="approval-email-superior"
                    hint="Optional. Lists the users with the Superior role; picking one uses their email address."
                    error={superiorsError ? `Could not load users: ${superiorsError}` : undefined}
                    className="mb-6 max-w-md"
                >
                    <CreatableSelect
                        id="approval-email-superior"
                        value={selectedSuperior ? String(selectedSuperior.id) : ''}
                        options={superiorOptions}
                        onChange={chooseSuperior}
                        placeholder={superiorsLoading ? 'Loading users...' : 'Select a superior'}
                        searchPlaceholder="Search by name or email"
                        emptyText="No user has the Superior role."
                        noun="user"
                        disabled={isSubmitting || superiorsLoading || Boolean(superiorsError)}
                    />
                </FormField>

                <FormField
                    label="Email Address"
                    htmlFor="approval-email"
                    required
                    hint={isCreate ? 'Each email can only be added once.' : undefined}
                    error={errors.email?.[0]}
                    className="max-w-md"
                >
                    <Input
                        id="approval-email"
                        name="email"
                        type="email"
                        autoComplete="off"
                        value={form.email}
                        onChange={(event) => onChange('email', event.target.value)}
                        placeholder={isCreate ? 'e.g. approver@example.com' : approvalEmail?.email}
                        maxLength={255}
                        aria-invalid={Boolean(errors.email)}
                        className={FIELD_INPUT_CLASS}
                        disabled={isSubmitting}
                        autoFocus
                    />
                </FormField>
            </FormSection>

            <FormActions
                note={
                    <>
                        <span className="text-red-500">*</span> Required fields
                    </>
                }
            >
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                {!isCreate && onDiscard && (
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
                    {isCreate ? (
                        <>
                            <Plus /> {isSubmitting ? 'Adding...' : 'Add Email'}
                        </>
                    ) : (
                        <>
                            <Save /> {isSubmitting ? 'Updating...' : 'Update Email'}
                        </>
                    )}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
