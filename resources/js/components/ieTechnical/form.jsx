import { BadgeCheck, ShieldCheck, Timer, Undo2 } from 'lucide-react';

import {
    StagePill,
    addDays,
    authorizedOnOf,
    deadlineOf,
    ieStatus,
} from '@/components/ieTechnical/ieTechnicalOptions';
import StageCard from '@/components/layout/stageCard';
import SignatureField from '@/components/signature/signatureField';
import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    PrimaryButton,
} from '@/components/layout/page';
import { formatOrderDate } from '@/components/order/orderOptions';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

const GRID = 'grid grid-cols-1 gap-6 md:grid-cols-2 2xl:grid-cols-3';

function formatTimestamp(value) {
    return new Date(value).toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/**
 * The IE Technical procedure of one order. The page owns the state:
 * onChange(name, value) updates one field, onDiscard restores the saved
 * values. No date is entered: the receive date is set in the background the
 * day SMV & CM are both saved (shown in the stage card once it is), the authorization date the day the signature is saved: signing is
 * authorizing (`form.authorized`), and removing the signature takes the
 * authorization off. `record` is the saved procedure (null until first saved);
 * `defaultDays` the deadline when the order has not set one. The
 * authorization is signed with the signature saved on the user's account
 * (`mySignatureUrl`, null without one). `signature` is { useMine, remove }:
 * signing with it, or taking the saved one off; onUseMySignature() and
 * onRemoveSignature() change it. A user without one draws or uploads it
 * once: onSaveMySignature(file) saves it to their account (and signs with
 * it); `isSavingSignature` while that runs.
 */
export default function IeTechnicalForm({
    form,
    record = null,
    defaultDays,
    signature = { useMine: false, remove: false },
    mySignatureUrl = null,
    isSavingSignature = false,
    errors = {},
    onChange,
    onUseMySignature,
    onSaveMySignature,
    onRemoveSignature,
    onSubmit,
    onDiscard,
    onCancel,
    isDirty = false,
    isSubmitting = false,
}) {
    const errorFor = (name) => errors[name]?.[0];

    const input = (name, { type = 'number', step = '0.01', placeholder, className } = {}) => (
        <Input
            id={`ie-${name}`}
            type={type}
            min={type === 'number' ? 0 : undefined}
            step={type === 'number' ? step : undefined}
            inputMode={type === 'number' ? (step === '1' ? 'numeric' : 'decimal') : undefined}
            value={form[name] ?? ''}
            onChange={(event) => onChange(name, event.target.value)}
            placeholder={placeholder}
            aria-invalid={Boolean(errorFor(name))}
            className={cn(FIELD_INPUT_CLASS, className)}
            disabled={isSubmitting}
        />
    );

    const deadline = deadlineOf(form, defaultDays);
    // Received once SMV & CM are both saved: the saved date, shown once it is.
    const received = record?.ie_receive_date || '';
    const stageItems = [
        {
            label: 'Requested Date',
            value: form.ie_request_date ? formatOrderDate(form.ie_request_date) : 'Not requested',
        },
        {
            label: 'Deadline for IE',
            value: `${deadline} day${deadline === 1 ? '' : 's'}`,
            hint: form.ie_request_date ? `Due ${formatOrderDate(addDays(form.ie_request_date, deadline))}` : 'Set on the Deadline page',
        },
        ...(received
            ? [{ label: 'Received Date', value: formatOrderDate(received), hint: 'When SMV & CM were saved' }]
            : []),
        {
            label: 'Delay or Advance',
            value: <StagePill status={ieStatus({ ...form, ie_receive_date: received }, defaultDays)} />,
            hint: `Against the ${deadline}-day deadline`,
        },
    ];
    const authorizedOn = authorizedOnOf(form);

    // A signature only stands with an authorization: taking one off takes the other off when saved.
    const signatureRemoved = signature.remove || !form.authorized;

    // Signing is authorizing: the signature is the authorization, and removing it takes the authorization off.
    // Authorizing for the first time submits the report: the order's creator is emailed on save.
    const firstAuthorization = form.authorized && !record?.authorized_on;
    let authorizationNote;
    if (signature.useMine) {
        authorizationNote = `Saving authorizes the SMV & CM${record?.authorized_on ? '' : ' today'} and records you as the one who authorized them.${
            firstAuthorization ? ' It also emails the report to the person who created the order.' : ''
        }`;
    } else if (form.authorized) {
        authorizationNote = `Authorized on ${formatOrderDate(authorizedOn)}${record?.authorizer?.name ? ` by ${record.authorizer.name}` : ''}.`;
    } else if (record?.authorized_on) {
        authorizationNote = 'Saving takes the authorization off.';
    } else {
        authorizationNote = 'Sign once IE & Technical approve the SMV & CM: signing authorizes them, dated the day it is saved.';
    }
    const signatureHint = [
        authorizationNote,
        mySignatureUrl
            ? 'Signs with the signature saved on your account. Change it on your profile.'
            : 'Draw or upload your signature (a PNG, JPG or WEBP image, 2 MB at most). It is saved to your account, so you only do this once.',
    ].join(' ');

    // A procedure nobody has saved yet was only started by creating the order.
    const savedNote = record?.updated_by
        ? `Last saved${record.editor?.name ? ` by ${record.editor.name}` : ''} on ${formatTimestamp(record.updated_at)}`
        : 'Not saved yet: IE was asked for SMV & CM when the order was created.';

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={Timer}
                title="IE (SMV & CM)"
                description="What IE sent. The received date is recorded for you the day SMV & CM are both saved."
                className={GRID}
            >
                <StageCard items={stageItems} className="md:col-span-2 2xl:col-span-3" />

                <FormField label="SMV" htmlFor="ie-smv" error={errorFor('smv')} hint="Standard minute value, e.g. 20.">
                    {input('smv', { type: 'number', placeholder: '0.00' })}
                </FormField>

                <FormField label="CM" htmlFor="ie-cm" error={errorFor('cm')} hint="Cost of making per piece, in US dollars.">
                    <div className="relative">
                        <span className="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-400">$</span>
                        {input('cm', { type: 'number', placeholder: '0.00', className: 'pl-7' })}
                    </div>
                </FormField>
            </FormSection>

            <FormSection
                icon={ShieldCheck}
                title="Authorization from IE & Technical"
                description="IE & Technical's authorization of the SMV & CM: signing authorizes them, dated the day it is saved; removing the signature takes the authorization off."
                className={GRID}
            >
                <SignatureField
                    savedUrl={record?.signature_url ?? null}
                    pendingUrl={signature.useMine ? mySignatureUrl : null}
                    removed={signatureRemoved}
                    // Without a signature on the account, drawing or uploading one saves it there.
                    attachable={!mySignatureUrl}
                    onAttach={onSaveMySignature}
                    onRemove={onRemoveSignature}
                    actions={
                        mySignatureUrl &&
                        !signature.useMine && (
                            <PrimaryButton type="button" size="sm" className="h-9 rounded-xl" onClick={onUseMySignature} disabled={isSubmitting}>
                                <BadgeCheck /> Use My Signature
                            </PrimaryButton>
                        )
                    }
                    emptyLabel={isSavingSignature ? 'Saving your signature...' : 'No signature attached'}
                    error={errorFor('signature') ?? errorFor('authorized')}
                    hint={signatureHint}
                    disabled={isSubmitting || isSavingSignature}
                />
            </FormSection>

            <FormActions note={savedNote}>
                <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={onCancel} disabled={isSubmitting}>
                    Cancel
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    className="h-10 rounded-xl"
                    onClick={onDiscard}
                    disabled={isSubmitting || !isDirty}
                >
                    <Undo2 /> Discard Changes
                </Button>
                <PrimaryButton type="submit" className="h-10 px-5" disabled={isSubmitting || !isDirty}>
                    <ShieldCheck /> {isSubmitting ? 'Authorizing...' : 'Authorize'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
