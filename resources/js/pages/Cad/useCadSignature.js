import { useState } from 'react';
import { toast } from 'sonner';

import { withoutError } from '@/lib/form-errors';
import { saveMySignature } from '@/pages/User/api';

// No change to the saved signature. `useMine`: sign with the signature saved on the user's account.
const SIGNATURE_UNCHANGED = { useMine: false, remove: false };

/** What the server takes for the signature, beside the entry's fields. */
export function signaturePayload(signature) {
    return { use_my_signature: signature.useMine, remove_signature: signature.remove };
}

/**
 * CAD's authorization signature on the add and edit pages. `accountUrl` is
 * the signature saved on the user's account (from the options; null without
 * one), and `setErrors` the page's error setter. A user without one draws or
 * uploads it once: saveMine(file) saves it to their account and signs with it.
 */
export function useCadSignature(accountUrl, setErrors) {
    const [signature, setSignature] = useState(SIGNATURE_UNCHANGED);
    const [savedUrl, setSavedUrl] = useState(null);
    const [isSaving, setIsSaving] = useState(false);

    const clearError = () => setErrors((previous) => withoutError(previous, 'signature'));

    const signWithMine = () => {
        setSignature({ ...SIGNATURE_UNCHANGED, useMine: true });
        clearError();
    };

    const saveMine = async (file) => {
        setIsSaving(true);
        clearError();

        try {
            const { signature_url: url } = await saveMySignature(file);
            setSavedUrl(url);
            signWithMine();
            toast.success('Signature saved to your account. From now on, sign with Use My Signature.', { style: { color: '#16a34a' } });
        } catch (error) {
            const message = error.payload?.errors?.signature?.[0] || error.message || 'Could not save your signature.';
            setErrors((previous) => ({ ...previous, signature: [message] }));
        } finally {
            setIsSaving(false);
        }
    };

    const remove = () => {
        setSignature({ ...SIGNATURE_UNCHANGED, remove: true });
        clearError();
    };

    const reset = () => setSignature(SIGNATURE_UNCHANGED);

    return {
        signature,
        mySignatureUrl: savedUrl ?? accountUrl ?? null,
        isSavingSignature: isSaving,
        signWithMine,
        saveMine,
        remove,
        reset,
    };
}
