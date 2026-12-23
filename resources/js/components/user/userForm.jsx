import { KeyRound, PenLine, Save, ShieldCheck, UserRound } from 'lucide-react';

import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    InitialsAvatar,
    PrimaryButton,
} from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/**
 * Create/edit form for a user: account details, password, and roles.
 * mode "create" requires a password; mode "edit" keeps the current one when left empty.
 * `roleSection` is the role picker (or the read-only role list) to show, and
 * `signatureSection` the user's signature (edit mode only).
 */
export default function UserForm({
    mode = 'create',
    form = {},
    onChange,
    onSubmit,
    onCancel,
    isSubmitting = false,
    errors = {},
    avatarPreview = '',
    roleSection = null,
    signatureSection = null,
    roleDescription = 'The user gets every permission in the roles you select.',
    submitLabel = 'Save',
    submittingLabel = 'Saving...',
}) {
    const isCreate = mode === 'create';
    const idPrefix = isCreate ? 'user' : 'edit-user';
    const errorFor = (key) => errors[key]?.[0];

    const field = (name, label, { type = 'text', placeholder, required = true, hint } = {}) => (
        <FormField label={label} htmlFor={`${idPrefix}-${name}`} required={required} hint={hint} error={errorFor(name)}>
            <Input
                id={`${idPrefix}-${name}`}
                name={name}
                type={type}
                value={form[name] || ''}
                onChange={onChange}
                placeholder={placeholder}
                aria-invalid={Boolean(errorFor(name))}
                className={FIELD_INPUT_CLASS}
                disabled={isSubmitting}
            />
        </FormField>
    );

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection icon={UserRound} title="Account Details" description="Who this person is and how to reach them.">
                <div className="space-y-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center">
                        {avatarPreview ? (
                            <img
                                src={avatarPreview}
                                alt="Profile photo preview"
                                className="h-20 w-20 shrink-0 rounded-full object-cover ring-4 ring-blue-100"
                            />
                        ) : form.name?.trim() ? (
                            <InitialsAvatar name={form.name} className="h-20 w-20 text-xl ring-4 ring-blue-50" />
                        ) : (
                            <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-500 ring-4 ring-blue-50">
                                <UserRound className="h-8 w-8" />
                            </div>
                        )}

                        <div className="space-y-2">
                            <Input
                                id={`${idPrefix}-avatar`}
                                name="avatar"
                                type="file"
                                accept="image/png,image/jpeg,image/jpg,image/webp"
                                className="sr-only"
                                onChange={onChange}
                                disabled={isSubmitting}
                            />
                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    asChild
                                    variant="outline"
                                    size="sm"
                                    className={cn('rounded-xl', isSubmitting && 'pointer-events-none opacity-50')}
                                >
                                    <label htmlFor={`${idPrefix}-avatar`}>{avatarPreview ? 'Change photo' : 'Upload photo'}</label>
                                </Button>
                                <p className="text-sm text-slate-500">{form.avatar?.name || 'No file chosen'}</p>
                            </div>
                            <p className="text-xs text-slate-400">PNG, JPG, JPEG or WEBP, up to 2 MB.</p>
                            {errorFor('avatar') && <p className="text-xs text-red-500">{errorFor('avatar')}</p>}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        {field('name', 'Full Name', { placeholder: 'e.g. John Doe' })}
                        {field('company_name', 'Company Name', { placeholder: 'e.g. Acme Inc.' })}
                        {field('email', 'Email', { type: 'email', placeholder: 'e.g. john@example.com' })}
                        {field('phone_number', 'Phone Number', { placeholder: '+1 555 123 4567' })}
                    </div>
                </div>
            </FormSection>

            <FormSection
                icon={KeyRound}
                title="Password"
                description={isCreate ? 'At least 6 characters.' : 'Leave both fields empty to keep the current password.'}
            >
                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    {field('password', isCreate ? 'Password' : 'New Password', {
                        type: 'password',
                        placeholder: isCreate ? '••••••••' : 'Leave empty to keep the current one',
                        required: isCreate,
                    })}
                    {field('c_password', isCreate ? 'Confirm Password' : 'Confirm New Password', {
                        type: 'password',
                        placeholder: isCreate ? '••••••••' : 'Repeat the new password',
                        required: isCreate,
                    })}
                </div>
            </FormSection>

            {signatureSection && (
                <FormSection
                    icon={PenLine}
                    title="Signature"
                    description="Used to sign authorizations, such as IE & Technical, in one click."
                >
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">{signatureSection}</div>
                </FormSection>
            )}

            {roleSection && (
                <FormSection icon={ShieldCheck} title="Roles" description={roleDescription}>
                    {roleSection}
                </FormSection>
            )}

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
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting}>
                    <Save /> {isSubmitting ? submittingLabel : submitLabel}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
