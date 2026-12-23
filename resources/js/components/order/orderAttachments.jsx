import { Camera, FileSpreadsheet, FileText, ImageIcon, Undo2, Upload, X } from 'lucide-react';
import { useEffect, useState } from 'react';

import { InlineAlert } from '@/components/layout/page';
import { ATTACHMENT_TYPES, ITEM_TYPES, formatFileSize } from '@/components/order/orderOptions';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

const TYPE_ICONS = {
    Image: ImageIcon,
    Techpack: FileText,
    'Physical Sample': Camera,
};

const extensionOf = (name = '') => name.split('.').pop()?.toLowerCase() ?? '';
const isSpreadsheet = (name) => ['xls', 'xlsx'].includes(extensionOf(name));
const sameFile = (a, b) => a.name === b.name && a.size === b.size && a.lastModified === b.lastModified;

/** A preview URL for a picked (not yet uploaded) file, released when the file goes away. */
function useObjectUrl(file) {
    const [url, setUrl] = useState(null);

    useEffect(() => {
        const next = URL.createObjectURL(file);
        setUrl(next);
        return () => URL.revokeObjectURL(next);
    }, [file]);

    return url;
}

/**
 * The files the buyer sent: one upload card per ticked "Item Received" type.
 * Picked files stay in form.attachments until the order is saved. Saved files
 * (edit form only) can be marked for removal, which form.remove_attachment_ids
 * records; nothing is deleted until the order is saved.
 */
export default function OrderAttachments({
    itemReceived = [],
    newFiles,
    savedAttachments = [],
    removedIds = [],
    errors = {},
    onChange,
    disabled = false,
    className,
}) {
    const types = ITEM_TYPES.filter((type) => itemReceived.includes(type));
    const orphaned = savedAttachments.filter((file) => !itemReceived.includes(file.type) && !removedIds.includes(file.id));

    if (types.length === 0 && orphaned.length === 0) {
        return null;
    }

    const setNewFiles = (field, files) => onChange('attachments', { ...newFiles, [field]: files });
    const toggleSaved = (id) =>
        onChange(
            'remove_attachment_ids',
            removedIds.includes(id) ? removedIds.filter((removedId) => removedId !== id) : [...removedIds, id],
        );

    const orphanedTypes = [...new Set(orphaned.map((file) => file.type))];

    return (
        <div className={cn('space-y-3', className)}>
            <div>
                <p className="text-[13px] font-medium text-slate-700">Buyer Files</p>
                <p className="mt-0.5 text-xs text-slate-400">
                    Attach what the buyer sent for each ticked item. Files are uploaded when you save the order.
                </p>
            </div>

            {types.length > 0 && (
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {types.map((type) => {
                        const { field } = ATTACHMENT_TYPES[type];

                        return (
                            <AttachmentCard
                                key={type}
                                type={type}
                                newFiles={newFiles[field]}
                                saved={savedAttachments.filter((file) => file.type === type)}
                                removedIds={removedIds}
                                error={firstError(errors, `attachments.${field}`)}
                                onNewFilesChange={(files) => setNewFiles(field, files)}
                                onToggleSaved={toggleSaved}
                                disabled={disabled}
                            />
                        );
                    })}
                </div>
            )}

            {orphaned.length > 0 && (
                <InlineAlert tone="amber">
                    {orphanedTypes.join(' and ')} {orphanedTypes.length > 1 ? 'are' : 'is'} unticked, so{' '}
                    {orphaned.length === 1 ? 'its saved file' : `${orphaned.length} saved files`} will be deleted when you
                    update the order. Tick {orphanedTypes.length > 1 ? 'them' : 'it'} again to keep{' '}
                    {orphaned.length === 1 ? 'it' : 'them'}.
                </InlineAlert>
            )}

            {errors.attachments?.[0] && <p className="text-xs text-red-500">{errors.attachments[0]}</p>}
        </div>
    );
}

function AttachmentCard({ type, newFiles, saved, removedIds, error, onNewFilesChange, onToggleSaved, disabled }) {
    const config = ATTACHMENT_TYPES[type];
    const Icon = TYPE_ICONS[type] ?? FileText;
    const isImageType = config.kind === 'image';

    const [problems, setProblems] = useState([]);
    const [isDragging, setIsDragging] = useState(false);

    const keptCount = saved.filter((file) => !removedIds.includes(file.id)).length + newFiles.length;

    // Checks type and size here so a wrong file is caught before the upload;
    // the server checks again. A file already picked is not added twice.
    const pickFiles = (fileList) => {
        const accepted = [];
        const rejected = [];

        Array.from(fileList || []).forEach((file) => {
            if (!config.extensions.includes(extensionOf(file.name))) {
                rejected.push(`${file.name} is not a ${config.formats} file.`);
            } else if (file.size > config.maxMb * 1024 * 1024) {
                rejected.push(`${file.name} is larger than ${config.maxMb} MB.`);
            } else if (![...newFiles, ...accepted].some((picked) => sameFile(picked, file))) {
                accepted.push(file);
            }
        });

        setProblems(rejected);
        if (accepted.length > 0) {
            onNewFilesChange([...newFiles, ...accepted]);
        }
    };

    const removeNewFile = (index) => onNewFilesChange(newFiles.filter((_, position) => position !== index));

    return (
        <div className={cn('rounded-2xl border bg-slate-50/60 p-4', error ? 'border-red-200' : 'border-slate-200')}>
            <div className="mb-3 flex items-center justify-between gap-2">
                <p className="flex items-center gap-2 text-sm font-semibold text-slate-800">
                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-blue-100 text-blue-600">
                        <Icon className="h-4 w-4" />
                    </span>
                    {config.title}
                </p>
                <span className="text-xs text-slate-500">
                    {keptCount} {keptCount === 1 ? 'file' : 'files'}
                </span>
            </div>

            <label
                onDragOver={(event) => {
                    event.preventDefault();
                    if (!disabled) setIsDragging(true);
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={(event) => {
                    event.preventDefault();
                    setIsDragging(false);
                    if (!disabled) pickFiles(event.dataTransfer.files);
                }}
                className={cn(
                    'flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed px-4 py-4 text-center transition focus-within:ring-2 focus-within:ring-blue-500/30',
                    isDragging ? 'border-blue-400 bg-blue-50' : 'border-slate-300 bg-white hover:border-blue-300 hover:bg-blue-50/40',
                    disabled && 'pointer-events-none opacity-60',
                )}
            >
                <input
                    type="file"
                    multiple
                    accept={config.accept}
                    className="sr-only"
                    disabled={disabled}
                    aria-label={`Upload ${config.title.toLowerCase()}`}
                    onChange={(event) => {
                        pickFiles(event.target.files);
                        // Lets the same file be picked again after it is removed.
                        event.target.value = '';
                    }}
                />
                <Upload className="h-5 w-5 text-blue-600" />
                <span className="text-xs font-medium text-slate-700">
                    <span className="text-blue-600">Click to upload</span> or drop files here
                </span>
                <span className="text-[11px] text-slate-400">
                    {config.formats} · up to {config.maxMb} MB each
                </span>
            </label>

            {(saved.length > 0 || newFiles.length > 0) &&
                (isImageType ? (
                    <div className="mt-3 grid grid-cols-4 gap-2">
                        {saved.map((file) => (
                            <SavedImage
                                key={file.id}
                                file={file}
                                removed={removedIds.includes(file.id)}
                                onToggle={() => onToggleSaved(file.id)}
                                disabled={disabled}
                            />
                        ))}
                        {newFiles.map((file, index) => (
                            <NewImage
                                key={`${file.name}-${file.size}-${file.lastModified}`}
                                file={file}
                                onRemove={() => removeNewFile(index)}
                                disabled={disabled}
                            />
                        ))}
                    </div>
                ) : (
                    <ul className="mt-3 space-y-2">
                        {saved.map((file) => (
                            <DocumentRow
                                key={file.id}
                                name={file.original_name}
                                size={file.size}
                                href={file.url}
                                removed={removedIds.includes(file.id)}
                                onAction={() => onToggleSaved(file.id)}
                                disabled={disabled}
                            />
                        ))}
                        {newFiles.map((file, index) => (
                            <DocumentRow
                                key={`${file.name}-${file.size}-${file.lastModified}`}
                                name={file.name}
                                size={file.size}
                                isNew
                                onAction={() => removeNewFile(index)}
                                disabled={disabled}
                            />
                        ))}
                    </ul>
                ))}

            {problems.map((problem) => (
                <p key={problem} className="mt-2 text-xs text-red-500">
                    {problem}
                </p>
            ))}
            {error && <p className="mt-2 text-xs text-red-500">{error}</p>}
        </div>
    );
}

function TileButton({ label, onClick, disabled, children }) {
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            aria-label={label}
            title={label}
            className="absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-white/95 text-slate-600 shadow-sm ring-1 ring-slate-200 transition hover:text-red-600 disabled:opacity-50"
        >
            {children}
        </button>
    );
}

function SavedImage({ file, removed, onToggle, disabled }) {
    return (
        <div className="group relative aspect-square">
            <a
                href={file.url}
                target="_blank"
                rel="noopener noreferrer"
                title={file.original_name}
                className={cn('block h-full w-full overflow-hidden rounded-lg ring-1 ring-slate-200', removed && 'pointer-events-none')}
            >
                <img
                    src={file.url}
                    alt={file.original_name}
                    loading="lazy"
                    className={cn('h-full w-full object-cover transition', removed && 'opacity-30 grayscale')}
                />
            </a>
            {removed && (
                <span className="pointer-events-none absolute inset-x-0 bottom-1 text-center text-[10px] font-semibold text-red-600">
                    Removing
                </span>
            )}
            <TileButton
                label={removed ? `Keep ${file.original_name}` : `Remove ${file.original_name}`}
                onClick={onToggle}
                disabled={disabled}
            >
                {removed ? <Undo2 className="h-3.5 w-3.5" /> : <X className="h-3.5 w-3.5" />}
            </TileButton>
        </div>
    );
}

function NewImage({ file, onRemove, disabled }) {
    const url = useObjectUrl(file);

    return (
        <div className="relative aspect-square">
            <div className="h-full w-full overflow-hidden rounded-lg ring-2 ring-blue-200" title={file.name}>
                {url && <img src={url} alt={file.name} className="h-full w-full object-cover" />}
            </div>
            <span className="pointer-events-none absolute bottom-1 left-1 rounded bg-blue-600 px-1 text-[9px] font-semibold uppercase text-white">
                New
            </span>
            <TileButton label={`Remove ${file.name}`} onClick={onRemove} disabled={disabled}>
                <X className="h-3.5 w-3.5" />
            </TileButton>
        </div>
    );
}

function DocumentRow({ name, size, href, isNew = false, removed = false, onAction, disabled }) {
    const DocIcon = isSpreadsheet(name) ? FileSpreadsheet : FileText;

    return (
        <li
            className={cn(
                'flex items-center gap-2.5 rounded-lg border bg-white px-2.5 py-2',
                isNew ? 'border-blue-200' : 'border-slate-200',
                removed && 'opacity-60',
            )}
        >
            <DocIcon className={cn('h-5 w-5 shrink-0', isSpreadsheet(name) ? 'text-emerald-600' : 'text-red-500')} />
            <div className="min-w-0 flex-1">
                {href && !removed ? (
                    <a
                        href={href}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="block truncate text-xs font-medium text-slate-800 hover:text-blue-600 hover:underline"
                        title={name}
                    >
                        {name}
                    </a>
                ) : (
                    <p className={cn('truncate text-xs font-medium text-slate-800', removed && 'line-through')} title={name}>
                        {name}
                    </p>
                )}
                <p className="text-[11px] text-slate-400">
                    {formatFileSize(size)}
                    {isNew && <span className="ml-1.5 font-semibold text-blue-600">· New</span>}
                    {removed && <span className="ml-1.5 font-semibold text-red-600">· Removing</span>}
                </p>
            </div>
            <button
                type="button"
                onClick={onAction}
                disabled={disabled}
                aria-label={removed ? `Keep ${name}` : `Remove ${name}`}
                title={removed ? 'Keep' : 'Remove'}
                className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-slate-500 transition hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
            >
                {removed ? <Undo2 className="h-4 w-4" /> : <X className="h-4 w-4" />}
            </button>
        </li>
    );
}
