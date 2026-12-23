import { Lock, X } from 'lucide-react';
import { useRef, useState } from 'react';

import { cn } from '@/lib/utils';

// A quick check before sending; the server does the full validation.
const EMAIL_PATTERN = /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/;

/**
 * An address field like a mail app's: typed addresses become chips on Enter,
 * Space, comma, semicolon, Tab or leaving the field, and pasted lists are split.
 * Backspace in the empty field removes the last chip that can be removed.
 *
 * `chips` is [{ key, label, detail, onRemove, lockedReason }]: a chip without
 * onRemove is fixed and shows a lock instead of an X. `onAdd(emails)` gets the new,
 * valid, lowercased addresses. Invalid ones stay in the field with a message.
 */
export default function RecipientInput({ id, label, chips, onAdd, placeholder, error, disabled, trailing }) {
    const inputRef = useRef(null);
    const [text, setText] = useState('');
    const [invalid, setInvalid] = useState('');

    const commit = (raw = text) => {
        const tokens = raw
            .split(/[\s,;]+/)
            .map((token) => token.trim().replace(/^<|>$/g, ''))
            .filter(Boolean);
        const good = tokens.filter((token) => EMAIL_PATTERN.test(token));
        const bad = tokens.filter((token) => !EMAIL_PATTERN.test(token));

        if (good.length > 0) {
            onAdd(good.map((token) => token.toLowerCase()));
        }

        setText(bad.join(', '));
        setInvalid(bad.length > 0 ? `${bad.join(', ')} ${bad.length === 1 ? 'is' : 'are'} not a valid email address.` : '');
    };

    const handleKeyDown = (event) => {
        if (['Enter', ' ', ',', ';'].includes(event.key) || (event.key === 'Tab' && text.trim())) {
            // Email addresses have no spaces, so Space ends one like Enter does.
            event.preventDefault();
            commit();
        } else if (event.key === 'Backspace' && !text) {
            chips.findLast((chip) => chip.onRemove)?.onRemove();
        }
    };

    const handlePaste = (event) => {
        const pasted = event.clipboardData.getData('text');
        if (/[\s,;]/.test(pasted.trim())) {
            event.preventDefault();
            commit(`${text} ${pasted}`);
        }
    };

    const message = invalid || error;

    return (
        <div>
            <div
                onClick={() => inputRef.current?.focus()}
                className={cn(
                    'flex min-h-10 cursor-text items-start gap-2 rounded-xl border bg-white px-3 py-1.5 transition-colors',
                    'focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-500/20',
                    message ? 'border-red-300' : 'border-slate-200 hover:border-slate-300',
                    disabled && 'pointer-events-none opacity-60',
                )}
            >
                <label htmlFor={id} className="w-7 shrink-0 pt-1 text-sm text-slate-500">
                    {label}
                </label>
                <div className="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                    {chips.map((chip) => (
                        <span
                            key={chip.key}
                            title={chip.onRemove ? chip.detail : chip.lockedReason || chip.detail}
                            className={cn(
                                'inline-flex max-w-full items-center gap-1 rounded-full border py-0.5 pl-2.5 pr-1 text-xs',
                                chip.onRemove ? 'border-slate-200 bg-slate-50 text-slate-700' : 'border-blue-100 bg-blue-50 text-blue-800',
                            )}
                        >
                            <span className="truncate">
                                <span className="font-medium text-slate-900">{chip.label}</span>
                                {chip.detail && chip.detail !== chip.label && <span className="text-slate-500"> {chip.detail}</span>}
                            </span>
                            {chip.onRemove ? (
                                <button
                                    type="button"
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        chip.onRemove();
                                    }}
                                    className="rounded-full p-0.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700"
                                    aria-label={`Remove ${chip.detail || chip.label}`}
                                >
                                    <X className="h-3 w-3" />
                                </button>
                            ) : (
                                <Lock className="mx-0.5 h-3 w-3 text-blue-400" aria-label={chip.lockedReason || 'Cannot be removed'} />
                            )}
                        </span>
                    ))}
                    <input
                        ref={inputRef}
                        id={id}
                        type="text"
                        inputMode="email"
                        value={text}
                        onChange={(event) => {
                            setText(event.target.value);
                            setInvalid('');
                        }}
                        onKeyDown={handleKeyDown}
                        onPaste={handlePaste}
                        onBlur={() => commit()}
                        placeholder={chips.length === 0 ? placeholder : ''}
                        disabled={disabled}
                        autoComplete="off"
                        className="min-w-[10rem] flex-1 bg-transparent py-1 text-sm text-slate-800 outline-none placeholder:text-slate-400"
                    />
                </div>
                {trailing}
            </div>
            {message && <p className="mt-1.5 text-xs text-red-500">{message}</p>}
        </div>
    );
}
