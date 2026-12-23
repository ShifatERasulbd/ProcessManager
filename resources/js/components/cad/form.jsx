import { BadgeCheck, ClipboardList, DraftingCompass, ShieldCheck, Undo2 } from 'lucide-react';

import { CONSUMPTION_UNITS } from '@/components/cad/cadOptions';
import CreatableSelect from '@/components/creatable-select';
import { StagePill, addDays, localDate, stageStatus } from '@/components/ieTechnical/ieTechnicalOptions';
import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    FormSection,
    PrimaryButton,
    StatusPill,
} from '@/components/layout/page';
import StageCard from '@/components/layout/stageCard';
import { formatOrderDate, orderLabel } from '@/components/order/orderOptions';
import SignatureField from '@/components/signature/signatureField';
import { formatAddedOn } from '@/components/supplier/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';

const GRID = 'grid grid-cols-1 gap-6 md:grid-cols-2';

/**
 * Create/edit form for a CAD entry: the order, and the one thing CAD gives
 * for it, the fabric consumption per piece. The page owns the state:
 * onChange(name, value) updates one field. `orders` are the orders it may be
 * tagged to (those without an entry, plus its own), each with the day CAD
 * was asked (the day the order was created; no need to wait for IE) and
 * CAD's deadline in days. No date is entered: the receive date is the day
 * the consumption is first saved.
 * mode "edit": pass the saved `entry` and `onDiscard`; Update and Discard
 * stay disabled until `isDirty`.
 * CAD authorizes the consumption by signing it with the signature saved on
 * the user's account (`mySignatureUrl`, null without one); it is optional:
 * CAD's part is done once the consumption is given. `signature` is
 * { useMine, remove }: signing with it, or taking the saved one off;
 * onUseMySignature() and onRemoveSignature() change it. A user without one
 * draws or uploads it once: onSaveMySignature(file) saves it to their account
 * (and signs with it); `isSavingSignature` while that runs.
 */
export default function CadForm({
    mode = 'create',
    entry = null,
    form,
    errors = {},
    orders = [],
    onChange,
    onSubmit,
    onCancel,
    onDiscard,
    isDirty = true,
    isSubmitting = false,
    signature = { useMine: false, remove: false },
    mySignatureUrl = null,
    isSavingSignature = false,
    onUseMySignature,
    onSaveMySignature,
    onRemoveSignature,
}) {
    const isCreate = mode === 'create';
    const errorFor = (name) => errors[name]?.[0];
    const orderOptions = orders.map((order) => ({ id: order.id, name: orderLabel(order) }));
    const order = orders.find((option) => String(option.id) === String(form.order_id));

    const requested = order?.cad_requested_on || null;
    const days = order?.cad_deadline_days ?? null;
    // Received the day the consumption is first saved: the saved date, shown once it is.
    const received = entry?.completed_at ? localDate(entry.completed_at) : null;
    const stageItems = [
        { label: 'Requested Date', value: !order ? 'Pick the order' : requested ? formatOrderDate(requested) : '—' },
        {
            label: 'Deadline for CAD',
            value: days !== null ? `${days} day${Number(days) === 1 ? '' : 's'}` : '—',
            hint: requested && days !== null ? `Due ${formatOrderDate(addDays(requested, days))}` : 'Set on the Deadline page',
        },
        ...(received ? [{ label: 'Received Date', value: formatOrderDate(received), hint: 'When the fabric consumption was saved' }] : []),
        {
            label: 'Delay or Advance',
            value: requested && days !== null ? <StagePill status={stageStatus(requested, received, Number(days))} /> : '—',
            hint: days !== null ? `Against the ${days}-day deadline` : undefined,
        },
    ];

    // Signing authorizes the consumption, dated the day it is saved.
    const isSigned = Boolean(entry?.signature_url) && !signature.remove;
    let authorizationNote;
    if (signature.useMine) {
        authorizationNote = 'Saving signs the fabric consumption today and records you as the one who authorized it.';
    } else if (isSigned) {
        authorizationNote = `Authorized on ${formatOrderDate(localDate(entry.signed_at))}${entry.signer?.name ? ` by ${entry.signer.name}` : ''}.`;
    } else if (entry?.signature_url) {
        authorizationNote = 'Saving takes the signature off.';
    } else {
        authorizationNote = 'Sign once the fabric consumption is checked: signing authorizes it, dated the day it is saved.';
    }
    const signatureHint = [
        authorizationNote,
        mySignatureUrl
            ? 'Signs with the signature saved on your account. Change it on your profile.'
            : 'Draw or upload your signature (a PNG, JPG or WEBP image, 2 MB at most). It is saved to your account, so you only do this once.',
    ].join(' ');

    return (
        <form onSubmit={onSubmit} noValidate className="space-y-6">
            <FormSection
                icon={ClipboardList}
                title="Order"
                description="The order this CAD entry is tagged to. Every order comes to CAD the day it is created, with no need to wait for IE; each has one CAD entry at most. Its details are beside the form."
                actions={!isCreate && isDirty && <StatusPill tone="amber">Unsaved changes</StatusPill>}
            >
                <FormField
                    label="Order"
                    htmlFor="cad-order_id"
                    required
                    error={errorFor('order_id')}
                    hint="Orders that have no CAD entry yet. Search by customer, style, item or buying office."
                    className="max-w-xl"
                >
                    <CreatableSelect
                        id="cad-order_id"
                        value={form.order_id}
                        options={orderOptions}
                        onChange={(id) => onChange('order_id', id)}
                        placeholder="Select order"
                        searchPlaceholder="Search customer, style, item..."
                        emptyText="No orders are waiting: every order already has a CAD entry."
                        noun="order"
                        invalid={Boolean(errorFor('order_id'))}
                        disabled={isSubmitting}
                    />
                </FormField>
            </FormSection>

            <FormSection
                icon={DraftingCompass}
                title="CAD (Fab Cons)"
                description="The fabric consumption per piece of this style. The received date is recorded for you the day the consumption is saved."
                className={GRID}
            >
                {!isCreate && entry && (
                    <p className="text-xs text-slate-500 md:col-span-2">
                        Added {formatAddedOn(entry.created_at)}
                        {entry.creator?.name && ` by ${entry.creator.name}`} · Last saved {formatAddedOn(entry.updated_at)}
                        {entry.editor?.name && ` by ${entry.editor.name}`}
                    </p>
                )}

                <StageCard items={stageItems} className="md:col-span-2" />

                <FormField
                    label="Fabric Consumption (per piece)"
                    htmlFor="cad-fabric_consumption"
                    required
                    error={errorFor('fabric_consumption') || errorFor('fabric_consumption_unit')}
                    hint="How much fabric one piece of this style takes, up to 4 decimals."
                    className="md:col-span-2 md:max-w-md"
                >
                    <div className="flex gap-2">
                        <Input
                            id="cad-fabric_consumption"
                            name="fabric_consumption"
                            type="number"
                            min={0}
                            step="0.0001"
                            inputMode="decimal"
                            value={form.fabric_consumption}
                            onChange={(event) => onChange('fabric_consumption', event.target.value)}
                            placeholder="0.00"
                            aria-invalid={Boolean(errorFor('fabric_consumption'))}
                            className={cn(FIELD_INPUT_CLASS, 'min-w-0 flex-1')}
                            disabled={isSubmitting}
                        />
                        <Select
                            value={form.fabric_consumption_unit}
                            onValueChange={(value) => onChange('fabric_consumption_unit', value)}
                            disabled={isSubmitting}
                        >
                            <SelectTrigger
                                aria-label="Unit"
                                className="w-[150px] shrink-0 rounded-xl border-slate-200 bg-white data-[size=default]:h-10"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {CONSUMPTION_UNITS.map((unit) => (
                                    <SelectItem key={unit.value} value={unit.value}>
                                        {unit.label} / piece
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </FormField>
            </FormSection>

            <FormSection
                icon={ShieldCheck}
                title="Authorization from CAD"
                description="CAD's authorization of the fabric consumption: signing authorizes it, dated the day it is saved. Optional: CAD's part is done once the consumption is given."
                className={GRID}
            >
                <SignatureField
                    savedUrl={entry?.signature_url ?? null}
                    pendingUrl={signature.useMine ? mySignatureUrl : null}
                    removed={signature.remove}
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
                    emptyLabel={isSavingSignature ? 'Saving your signature...' : 'Not signed'}
                    error={errorFor('signature')}
                    hint={signatureHint}
                    disabled={isSubmitting || isSavingSignature}
                />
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
                    <ShieldCheck /> {isSubmitting ? 'Authorizing...' : 'Authorize'}
                </PrimaryButton>
            </FormActions>
        </form>
    );
}
