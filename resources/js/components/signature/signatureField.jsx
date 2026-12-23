import { PenLine, Trash2, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import SignaturePadDialog from '@/components/signature/signaturePad';
import { FormField } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

// Must match App\Support\Signatures::EXTENSIONS and MAX_KB.
const ACCEPTED_TYPES = ['image/png', 'image/jpeg', 'image/webp'];
const MAX_BYTES = 2 * 1024 * 1024;

/** A temporary URL showing `file` (null when there is none); revoked when it changes. */
function useObjectUrl(file) {
    const [url, setUrl] = useState(null);

    useEffect(() => {
        if (!file) {
            setUrl(null);
            return undefined;
        }

        const objectUrl = URL.createObjectURL(file);
        setUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [file]);

    return url;
}

/**
 * A signature, drawn on a pad or uploaded as an image. `savedUrl` is the
 * saved signature; `file` (or `pendingUrl`) one chosen but not saved yet;
 * `removed` hides the saved one. onAttach(file) and onRemove() report
 * changes; the page saves them with the rest of its form. `actions` are
 * extra buttons; `attachable={false}` hides Draw and Upload Image (onRemove
 * stays); `readOnly` only shows the signature.
 */
export default function SignatureField({
    label = 'Signature',
    savedUrl = null,
    file = null,
    pendingUrl = null,
    removed = false,
    onAttach,
    onRemove,
    actions = null,
    attachable = true,
    readOnly = false,
    emptyLabel = 'No signature attached',
    hint,
    error,
    disabled = false,
    className,
}) {
    const inputRef = useRef(null);
    const [isDrawing, setIsDrawing] = useState(false);
    const [fileError, setFileError] = useState('');
    const previewUrl = useObjectUrl(file);
    const shownUrl = previewUrl || pendingUrl || (removed ? null : savedUrl);

    const attach = (chosen) => {
        setFileError('');
        onAttach(chosen);
    };

    const handleFile = (event) => {
        const chosen = event.target.files?.[0];
        // Let the same file be chosen again after removing it.
        event.target.value = '';

        if (!chosen) {
            return;
        }
        if (!ACCEPTED_TYPES.includes(chosen.type)) {
            setFileError('Choose a PNG, JPG or WEBP image of your signature.');
            return;
        }
        if (chosen.size > MAX_BYTES) {
            setFileError('The signature image must be 2 MB or smaller.');
            return;
        }

        attach(chosen);
    };

    return (
        <FormField label={label} error={fileError || error} hint={hint} className={className}>
            <div
                className={cn(
                    'flex h-24 items-center justify-center rounded-xl border bg-white px-3',
                    shownUrl ? 'border-slate-200' : 'border-dashed border-slate-300',
                    (fileError || error) && 'border-red-300',
                )}
            >
                {shownUrl ? (
                    <img src={shownUrl} alt="Signature" className="max-h-20 max-w-full object-contain" />
                ) : (
                    <span className="text-xs text-slate-400">{emptyLabel}</span>
                )}
            </div>

            {!readOnly && (
                <div className="mt-2 flex flex-wrap items-center gap-2">
                    {actions}
                    {attachable && (
                        <>
                            <Button type="button" variant="outline" size="sm" className="h-9 rounded-xl" onClick={() => setIsDrawing(true)} disabled={disabled}>
                                <PenLine /> {shownUrl ? 'Draw Again' : 'Draw'}
                            </Button>
                            <Button type="button" variant="outline" size="sm" className="h-9 rounded-xl" onClick={() => inputRef.current?.click()} disabled={disabled}>
                                <Upload /> Upload Image
                            </Button>
                        </>
                    )}
                    {shownUrl && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-9 rounded-xl text-red-600 hover:bg-red-50 hover:text-red-700"
                            onClick={() => {
                                setFileError('');
                                onRemove();
                            }}
                            disabled={disabled}
                        >
                            <Trash2 /> Remove
                        </Button>
                    )}
                    {attachable && (
                        <input
                            ref={inputRef}
                            type="file"
                            accept={ACCEPTED_TYPES.join(',')}
                            className="hidden"
                            onChange={handleFile}
                            aria-label="Upload a signature image"
                        />
                    )}
                </div>
            )}

            {!readOnly && attachable && <SignaturePadDialog open={isDrawing} onOpenChange={setIsDrawing} onUse={attach} />}
        </FormField>
    );
}
