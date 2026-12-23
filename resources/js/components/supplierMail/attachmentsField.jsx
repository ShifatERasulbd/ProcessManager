import { FileText, ImageIcon, Paperclip, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';

import { FormCheckbox } from '@/components/layout/page';
import { formatFileSize } from '@/components/order/orderOptions';
import { plural } from '@/components/supplierMail/mailParts';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Must match OrderSupplierEmailController::MAX_ATTACHMENT_BYTES: order files and uploads together. */
export const MAX_ATTACHMENT_BYTES = 15 * 1024 * 1024;

/** Must match OrderSupplierEmailController: MAX_UPLOADS, MAX_UPLOAD_KB and UPLOAD_EXTENSIONS. */
export const MAX_UPLOADS = 10;
export const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;
export const UPLOAD_EXTENSIONS = [
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt',
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'zip', 'rar', '7z', 'ai', 'psd', 'dxf',
];

const isImage = (name = '', mime = '') => mime.startsWith('image/') || /\.(jpe?g|png|gif|webp|heic)$/i.test(name);

/** The total size of the picked order files and the uploaded files. */
export function attachmentBytes(files, attachmentIds, uploads) {
    const fromOrder = files.filter((file) => attachmentIds.has(file.id)).reduce((sum, file) => sum + Number(file.size || 0), 0);
    return fromOrder + uploads.reduce((sum, upload) => sum + upload.file.size, 0);
}

function FileChip({ icon: Icon, name, size, active, tag, children }) {
    return (
        <span
            className={cn(
                'flex max-w-full items-center gap-2 rounded-lg border px-2.5 py-1.5 text-xs transition-colors',
                active ? 'border-blue-200 bg-blue-50 text-blue-800' : 'border-slate-200 text-slate-600',
            )}
        >
            {children}
            <Icon className="h-3.5 w-3.5 shrink-0" />
            {tag && <span className="shrink-0 font-semibold">{tag}</span>}
            <span className="truncate">{name}</span>
            <span className="shrink-0 text-slate-400">{formatFileSize(size)}</span>
        </span>
    );
}

/**
 * The email's attachments: the order's files, ticked to include, and files
 * added from the computer with "Attach files" or by dropping them here. An
 * order file with a `style_label` ("Style 160") shows it, for emails that
 * cover several styles.
 * `uploads` is [{ key, file }]; onAddUploads gets the new File objects that
 * passed the type and size checks.
 */
export default function AttachmentsField({ files, attachmentIds, uploads, error, disabled, onToggleFile, onAddUploads, onRemoveUpload }) {
    const inputRef = useRef(null);
    const [isDragging, setIsDragging] = useState(false);
    const [problem, setProblem] = useState('');

    const total = attachmentBytes(files, attachmentIds, uploads);
    const pickedCount = files.filter((file) => attachmentIds.has(file.id)).length + uploads.length;
    const isOverLimit = total > MAX_ATTACHMENT_BYTES;

    const addFiles = (fileList) => {
        const problems = [];
        const accepted = [];

        Array.from(fileList || []).forEach((file) => {
            const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
            if (!UPLOAD_EXTENSIONS.includes(extension)) {
                problems.push(`${file.name} cannot be attached: use PDF, Office, text, image, zip or design files.`);
            } else if (file.size > MAX_UPLOAD_BYTES) {
                problems.push(`${file.name} is larger than ${formatFileSize(MAX_UPLOAD_BYTES)}.`);
            } else {
                accepted.push(file);
            }
        });

        const room = Math.max(0, MAX_UPLOADS - uploads.length);
        if (accepted.length > room) {
            problems.push(`You can attach at most ${MAX_UPLOADS} files of your own.`);
            accepted.splice(room);
        }

        setProblem(problems.join(' '));
        if (accepted.length > 0) {
            onAddUploads(accepted);
        }
    };

    const message = problem || error;

    return (
        <div
            onDragOver={(event) => {
                event.preventDefault();
                if (!disabled) {
                    setIsDragging(true);
                }
            }}
            onDragLeave={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) {
                    setIsDragging(false);
                }
            }}
            onDrop={(event) => {
                event.preventDefault();
                setIsDragging(false);
                if (!disabled) {
                    addFiles(event.dataTransfer.files);
                }
            }}
            className={cn(
                'rounded-xl border border-dashed p-3 transition-colors',
                isDragging ? 'border-blue-400 bg-blue-50/60' : 'border-slate-200',
            )}
        >
            <div className="mb-2 flex items-center justify-between gap-3">
                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Attachments</p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="h-8 rounded-lg"
                    onClick={() => inputRef.current?.click()}
                    disabled={disabled || uploads.length >= MAX_UPLOADS}
                >
                    <Upload className="h-3.5 w-3.5" /> Attach files
                </Button>
                <input
                    ref={inputRef}
                    type="file"
                    multiple
                    hidden
                    accept={UPLOAD_EXTENSIONS.map((extension) => `.${extension}`).join(',')}
                    onChange={(event) => {
                        addFiles(event.target.files);
                        // Lets the same file be picked again after removing it.
                        event.target.value = '';
                    }}
                />
            </div>

            {files.length > 0 && (
                <>
                    <p className="mb-1.5 text-[11px] font-medium text-slate-400">From this order</p>
                    <div className="mb-3 flex flex-wrap gap-2">
                        {files.map((file) => {
                            const checked = attachmentIds.has(file.id);

                            return (
                                <label key={file.id} className="max-w-full cursor-pointer">
                                    <FileChip
                                        icon={file.is_image || isImage(file.original_name, file.mime_type) ? ImageIcon : FileText}
                                        name={file.original_name}
                                        size={file.size}
                                        active={checked}
                                        tag={file.style_label}
                                    >
                                        <FormCheckbox checked={checked} disabled={disabled} onCheckedChange={() => onToggleFile(file.id)} />
                                    </FileChip>
                                </label>
                            );
                        })}
                    </div>
                </>
            )}

            {uploads.length > 0 && (
                <>
                    <p className="mb-1.5 text-[11px] font-medium text-slate-400">Added by you</p>
                    <div className="mb-3 flex flex-wrap gap-2">
                        {uploads.map((upload) => (
                            <FileChip
                                key={upload.key}
                                icon={isImage(upload.file.name, upload.file.type) ? ImageIcon : FileText}
                                name={upload.file.name}
                                size={upload.file.size}
                                active
                            >
                                <button
                                    type="button"
                                    onClick={() => onRemoveUpload(upload.key)}
                                    disabled={disabled}
                                    className="-ml-1 rounded p-0.5 text-blue-400 hover:bg-blue-100 hover:text-blue-700"
                                    aria-label={`Remove ${upload.file.name}`}
                                >
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            </FileChip>
                        ))}
                    </div>
                </>
            )}

            {files.length === 0 && uploads.length === 0 && (
                <p className="mb-2 text-xs text-slate-400">Drop files here, or click Attach files.</p>
            )}

            <p className={cn('flex items-center gap-1 text-xs', isOverLimit || message ? 'text-red-500' : 'text-slate-500')}>
                <Paperclip className="h-3.5 w-3.5 shrink-0" />
                {message ||
                    (isOverLimit
                        ? `The files add up to ${formatFileSize(total)}. One email can carry at most ${formatFileSize(MAX_ATTACHMENT_BYTES)}.`
                        : `${plural(pickedCount, 'file')} · ${formatFileSize(total)} of ${formatFileSize(MAX_ATTACHMENT_BYTES)} allowed`)}
            </p>
        </div>
    );
}
