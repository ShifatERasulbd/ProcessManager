import { Braces, Eye, LoaderCircle, Mails, RotateCcw, Save, Undo2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { toast } from 'sonner';

import {
    FIELD_INPUT_CLASS,
    FormActions,
    FormField,
    InlineAlert,
    LoadingState,
    PageHeader,
    Panel,
    PrimaryButton,
    StatusPill,
} from '@/components/layout/page';
import { formatDateTime } from '@/components/supplierMail/mailParts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useAppContext } from '@/context/AppContext';
import { firstError } from '@/lib/form-errors';
import { cn } from '@/lib/utils';

import { fetchEmailTemplates, previewEmailTemplate, saveEmailTemplate } from './api';

const TEXTAREA_CLASS =
    'flex w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm leading-relaxed text-slate-800 shadow-xs placeholder:text-slate-400 hover:border-slate-300 focus-visible:border-blue-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500/20 aria-invalid:border-red-300 disabled:opacity-50';

const PREVIEW_DELAY_MS = 400;

/** Compared as the server saves it: line ends as \n, no spaces around. */
const tidy = (value) => String(value ?? '').replace(/\r\n/g, '\n').trim();

const sameText = (a, b, fields) => fields.every((field) => tidy(a?.[field.key]) === tidy(b?.[field.key]));

/** The {placeholders} in `value` that the template does not have. */
function unknownPlaceholders(value, template) {
    const known = new Set(template.placeholders.map((placeholder) => placeholder.name));
    const used = [...String(value ?? '').matchAll(/\{([a-z_]+)\}/g)].map((match) => match[1]);

    return [...new Set(used)].filter((name) => !known.has(name));
}

/** Groups the templates as the server lists them: [{ group, templates }]. */
function groupTemplates(templates) {
    const groups = [];

    templates.forEach((template) => {
        const last = groups[groups.length - 1];
        if (last && last.group === template.group) {
            last.templates.push(template);
        } else {
            groups.push({ group: template.group, templates: [template] });
        }
    });

    return groups;
}

/**
 * Super Admin only. The wording of every email the system sends: pick an
 * email, change its subject, heading, message, button or closing note with
 * {placeholders}, see it drawn for a made-up order, and save. What each
 * email lists (the order's details and so on) is filled in by the system.
 */
export default function EmailTemplates() {
    const { setPageTitle } = useAppContext();
    const [searchParams, setSearchParams] = useSearchParams();
    const [templates, setTemplates] = useState(null);
    const [loadError, setLoadError] = useState('');
    // The text being written, by template, kept while another email is open.
    const [drafts, setDrafts] = useState({});
    const [errors, setErrors] = useState({});
    const [isSaving, setIsSaving] = useState(false);
    const [preview, setPreview] = useState(null);
    const [previewError, setPreviewError] = useState('');
    const [isPreviewing, setIsPreviewing] = useState(false);
    const [previewHeight, setPreviewHeight] = useState(640);
    const fieldRefs = useRef({});
    // Where a placeholder goes: the field last typed in and its cursor.
    const cursorRef = useRef(null);

    useEffect(() => {
        setPageTitle('Email Templates');
    }, [setPageTitle]);

    useEffect(() => {
        let ignore = false;

        fetchEmailTemplates()
            .then((payload) => {
                if (!ignore) {
                    setTemplates(payload.templates);
                    setLoadError('');
                }
            })
            .catch((error) => {
                if (!ignore) {
                    setLoadError(error.message || 'Failed to load the email templates.');
                }
            });

        return () => {
            ignore = true;
        };
    }, []);

    const selectedKey = searchParams.get('template') || templates?.[0]?.key;
    const template = useMemo(() => templates?.find((item) => item.key === selectedKey) ?? templates?.[0] ?? null, [templates, selectedKey]);
    const text = template ? (drafts[template.key] ?? template.text) : null;

    const isDirtyFor = useCallback(
        (item) => Boolean(drafts[item.key]) && !sameText(drafts[item.key], item.text, item.fields),
        [drafts],
    );
    const isDirty = template ? isDirtyFor(template) : false;
    const isStandard = template ? sameText(text, template.defaults, template.fields) : true;
    const anyDirty = templates ? templates.some(isDirtyFor) : false;

    // Leaving the page loses what was not saved: the browser asks first.
    useEffect(() => {
        if (!anyDirty) {
            return undefined;
        }

        const warn = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [anyDirty]);

    // The preview follows the text, a moment after typing stops.
    const previewText = text ? JSON.stringify(text) : '';
    useEffect(() => {
        if (!template) {
            return undefined;
        }

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            setIsPreviewing(true);
            try {
                const next = await previewEmailTemplate(template.key, JSON.parse(previewText), controller.signal);
                setPreview(next);
                setPreviewError('');
            } catch (error) {
                if (error.name !== 'AbortError') {
                    setPreviewError(error.message || 'The preview could not be drawn.');
                }
            } finally {
                if (!controller.signal.aborted) {
                    setIsPreviewing(false);
                }
            }
        }, PREVIEW_DELAY_MS);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [template, previewText]);

    const select = (key) => {
        setErrors({});
        setPreviewError('');
        cursorRef.current = null;
        setSearchParams({ template: key }, { replace: true });
    };

    const change = (field, value) => {
        setDrafts((previous) => ({ ...previous, [template.key]: { ...(previous[template.key] ?? template.text), [field]: value } }));
        setErrors((previous) => Object.fromEntries(Object.entries(previous).filter(([key]) => key !== field)));
    };

    const rememberCursor = (field, event) => {
        cursorRef.current = { field, start: event.target.selectionStart, end: event.target.selectionEnd };
    };

    /** Puts `{name}` where the cursor was, in the field last used (the message, before any). */
    const insertPlaceholder = (name) => {
        const fallback = template.fields.find((field) => field.key === 'body') ?? template.fields[0];
        const cursor = cursorRef.current && template.fields.some((field) => field.key === cursorRef.current.field) ? cursorRef.current : null;
        const field = cursor?.field ?? fallback.key;
        const current = String(text[field] ?? '');
        const start = cursor?.start ?? current.length;
        const end = cursor?.end ?? current.length;
        const token = `{${name}}`;

        change(field, current.slice(0, start) + token + current.slice(end));

        const caret = start + token.length;
        cursorRef.current = { field, start: caret, end: caret };
        requestAnimationFrame(() => {
            const element = fieldRefs.current[field];
            if (element) {
                element.focus();
                element.setSelectionRange(caret, caret);
            }
        });
    };

    const discard = () => {
        setDrafts((previous) => {
            const next = { ...previous };
            delete next[template.key];
            return next;
        });
        setErrors({});
    };

    const restoreStandard = () => {
        setDrafts((previous) => ({ ...previous, [template.key]: { ...template.defaults } }));
        setErrors({});
    };

    const handleSave = async (event) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});

        try {
            const { template: saved } = await saveEmailTemplate(template.key, text);
            setTemplates((previous) => previous.map((item) => (item.key === saved.key ? saved : item)));
            setDrafts((previous) => {
                const next = { ...previous };
                delete next[saved.key];
                return next;
            });
            toast.success(saved.customized ? `Saved. “${saved.name}” emails use your text from now on.` : `Saved. “${saved.name}” emails use the standard text.`, {
                style: { color: '#16a34a' },
            });
        } catch (error) {
            setErrors(error.payload?.errors || {});
            if (!error.payload?.errors) {
                toast.error(error.message || 'Failed to save the email template.', { style: { color: '#dc2626' } });
            }
        } finally {
            setIsSaving(false);
        }
    };

    if (!templates) {
        return loadError ? <InlineAlert tone="red">{loadError}</InlineAlert> : <LoadingState label="Loading the email templates..." />;
    }

    const changedCount = templates.filter((item) => item.customized).length;

    return (
        <div className="space-y-6">
            <PageHeader
                eyebrow="Super Admin"
                title="Email Templates"
                description="The wording of every email the system sends. Change an email’s subject, heading, message, button or closing note; its {placeholders} are filled in for each email it sends."
            />

            <div className="grid gap-6 lg:grid-cols-[290px_minmax(0,1fr)]">
                <Panel
                    icon={Mails}
                    title="Emails"
                    description={changedCount === 0 ? 'All use the standard text.' : `${changedCount} of ${templates.length} use your text.`}
                    className="self-start lg:sticky lg:top-4"
                >
                    <nav className="border-t border-slate-100 pb-3" aria-label="Email templates">
                        {groupTemplates(templates).map(({ group, templates: items }) => (
                            <div key={group} className="pt-3">
                                <p className="px-6 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">{group}</p>
                                <ul className="space-y-0.5 px-3">
                                    {items.map((item) => {
                                        const active = item.key === template.key;
                                        const dirty = isDirtyFor(item);

                                        return (
                                            <li key={item.key}>
                                                <button
                                                    type="button"
                                                    onClick={() => select(item.key)}
                                                    aria-current={active ? 'page' : undefined}
                                                    className={cn(
                                                        'flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left transition',
                                                        active ? 'bg-blue-50 ring-1 ring-inset ring-blue-100' : 'hover:bg-slate-50',
                                                    )}
                                                >
                                                    <span className="min-w-0 flex-1">
                                                        <span className={cn('block truncate text-sm font-medium', active ? 'text-blue-700' : 'text-slate-800')}>
                                                            {item.name}
                                                        </span>
                                                        <span className="block truncate text-xs text-slate-500">To: {item.to}</span>
                                                    </span>
                                                    {dirty && <span className="size-2 shrink-0 rounded-full bg-amber-500" title="Not saved" aria-label="Not saved" />}
                                                    {item.customized && (
                                                        <StatusPill tone="violet" className="shrink-0 normal-case">
                                                            Changed
                                                        </StatusPill>
                                                    )}
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}
                    </nav>
                </Panel>

                <div className="min-w-0 space-y-6">
                    <form onSubmit={handleSave} noValidate className="space-y-6">
                        <Panel
                            icon={Mails}
                            title={template.name}
                            description={template.when}
                            actions={
                                <StatusPill tone={template.customized ? 'violet' : 'slate'} className="normal-case">
                                    {template.customized ? 'Your text' : 'Standard text'}
                                </StatusPill>
                            }
                        >
                            <div className="grid gap-6 border-t border-slate-100 p-6 xl:grid-cols-[minmax(0,1fr)_260px]">
                                <div className="min-w-0 space-y-5">
                                    <dl className="grid gap-3 rounded-xl bg-slate-50 p-4 text-sm ring-1 ring-inset ring-slate-100 sm:grid-cols-2">
                                        <div className="min-w-0">
                                            <dt className="text-xs text-slate-500">Sent to</dt>
                                            <dd className="font-medium text-slate-800">{template.to}</dd>
                                        </div>
                                        <div className="min-w-0">
                                            <dt className="text-xs text-slate-500">From</dt>
                                            <dd className="font-medium text-slate-800">{template.from}</dd>
                                        </div>
                                    </dl>

                                    {template.fields.map((field) => {
                                        const value = text[field.key] ?? '';
                                        const unknown = unknownPlaceholders(value, template);
                                        const error =
                                            firstError(errors, field.key) ||
                                            (unknown.length > 0
                                                ? `${unknown.map((name) => `{${name}}`).join(', ')} ${unknown.length === 1 ? 'is not a placeholder' : 'are not placeholders'} of this email.`
                                                : '');
                                        const common = {
                                            id: `template-${field.key}`,
                                            value,
                                            maxLength: field.max,
                                            disabled: isSaving,
                                            'aria-invalid': Boolean(error),
                                            onChange: (event) => {
                                                change(field.key, event.target.value);
                                                rememberCursor(field.key, event);
                                            },
                                            onSelect: (event) => rememberCursor(field.key, event),
                                            onFocus: (event) => rememberCursor(field.key, event),
                                            ref: (element) => {
                                                fieldRefs.current[field.key] = element;
                                            },
                                        };

                                        return (
                                            <FormField
                                                key={field.key}
                                                label={field.label}
                                                htmlFor={common.id}
                                                required={field.required}
                                                hint={field.hint}
                                                error={error}
                                            >
                                                {field.multiline ? (
                                                    <textarea {...common} rows={field.key === 'body' ? 8 : 3} className={cn(TEXTAREA_CLASS, field.key === 'body' ? 'min-h-44' : 'min-h-20')} />
                                                ) : (
                                                    <Input {...common} className={FIELD_INPUT_CLASS} />
                                                )}
                                            </FormField>
                                        );
                                    })}
                                </div>

                                <aside className="space-y-4 xl:sticky xl:top-4 xl:self-start">
                                    <div className="rounded-xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-100">
                                        <p className="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            <Braces className="size-3.5" /> Placeholders
                                        </p>
                                        <p className="mt-1 text-xs text-slate-500">Click one to put it where your cursor is. Each email gets the real value.</p>
                                        <ul className="mt-3 space-y-2.5">
                                            {template.placeholders.map((placeholder) => (
                                                <li key={placeholder.name}>
                                                    <button
                                                        type="button"
                                                        onClick={() => insertPlaceholder(placeholder.name)}
                                                        disabled={isSaving}
                                                        className="rounded-lg bg-white px-2 py-0.5 font-mono text-xs text-blue-700 ring-1 ring-inset ring-slate-200 transition hover:bg-blue-50 hover:ring-blue-200"
                                                    >
                                                        {`{${placeholder.name}}`}
                                                    </button>
                                                    <p className="mt-0.5 text-xs leading-snug text-slate-500">{placeholder.description}</p>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>

                                    {template.includes.length > 0 && (
                                        <div className="rounded-xl p-4 ring-1 ring-inset ring-slate-100">
                                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Filled in by the system</p>
                                            <ul className="mt-2 list-disc space-y-1 pl-4 text-xs leading-snug text-slate-500">
                                                {template.includes.map((line) => (
                                                    <li key={line}>{line}</li>
                                                ))}
                                            </ul>
                                        </div>
                                    )}
                                </aside>
                            </div>
                        </Panel>

                        <FormActions
                            note={
                                template.customized
                                    ? `Your text, saved ${formatDateTime(template.updated_at)}${template.updated_by?.name ? ` by ${template.updated_by.name}` : ''}.`
                                    : 'Uses the standard text.'
                            }
                        >
                            <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={restoreStandard} disabled={isSaving || isStandard} title="Puts the standard text in the form; save to use it">
                                <RotateCcw /> Standard text
                            </Button>
                            <Button type="button" variant="outline" className="h-10 rounded-xl" onClick={discard} disabled={isSaving || !isDirty}>
                                <Undo2 /> Discard
                            </Button>
                            <PrimaryButton type="submit" className="h-10 px-5" disabled={isSaving || !isDirty}>
                                <Save /> {isSaving ? 'Saving...' : 'Save'}
                            </PrimaryButton>
                        </FormActions>
                    </form>

                    <Panel
                        icon={Eye}
                        title="Preview"
                        description="Drawn with the text above for a made-up order and people. Nothing is sent."
                        actions={isPreviewing && <LoaderCircle className="size-4 animate-spin text-slate-400" aria-label="Updating the preview" />}
                    >
                        <div className="border-t border-slate-100">
                            {previewError && (
                                <div className="p-4">
                                    <InlineAlert tone="red">{previewError}</InlineAlert>
                                </div>
                            )}
                            {preview ? (
                                <>
                                    <div className="flex gap-3 border-b border-slate-100 px-6 py-3 text-sm">
                                        <span className="shrink-0 text-slate-500">Subject</span>
                                        <span className="min-w-0 font-medium break-words text-slate-900">{preview.subject}</span>
                                    </div>
                                    <iframe
                                        title={`Preview of ${template.name}`}
                                        srcDoc={preview.html}
                                        // No scripts; the same origin only so its height can be read.
                                        sandbox="allow-same-origin"
                                        onLoad={(event) => {
                                            const height = event.currentTarget.contentDocument?.documentElement?.scrollHeight;
                                            if (height) {
                                                setPreviewHeight(height);
                                            }
                                        }}
                                        style={{ height: previewHeight }}
                                        className={cn('block w-full rounded-b-2xl transition-opacity', isPreviewing && 'opacity-60')}
                                    />
                                </>
                            ) : (
                                !previewError && <LoadingState label="Drawing the preview..." />
                            )}
                        </div>
                    </Panel>
                </div>
            </div>
        </div>
    );
}
