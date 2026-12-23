import { useEffect, useId, useMemo, useRef, useState } from 'react';
import { Check, ChevronDown, Loader2, Plus, Search } from 'lucide-react';
import { Popover as PopoverPrimitive } from 'radix-ui';

import { cn } from '@/lib/utils';

const squish = (text) => text.trim().replace(/\s+/g, ' ');

/**
 * A select that can also add a missing entry. Type to filter the list; when
 * no entry matches the typed name exactly, an "Add" row saves it through
 * onCreate(name) (which must resolve to { id, name }) and selects it.
 *
 * value is the selected id as a string; onChange receives the new id as a string.
 * Without onCreate it is a searchable select only; footerHint then replaces
 * the "Add" hint under the list (none when not given).
 */
export default function CreatableSelect({
    id,
    value,
    options = [],
    onChange,
    onCreate,
    placeholder = 'Select...',
    searchPlaceholder = 'Search or type a new name',
    emptyText = 'Nothing here yet. Type a name to add it.',
    noun = 'entry',
    footerHint,
    maxLength,
    invalid = false,
    disabled = false,
}) {
    const listId = useId();
    const inputRef = useRef(null);
    const itemRefs = useRef([]);

    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [activeIndex, setActiveIndex] = useState(0);
    const [isCreating, setIsCreating] = useState(false);
    const [createError, setCreateError] = useState('');

    const selected = options.find((option) => String(option.id) === String(value));
    const typed = squish(query);

    const filtered = useMemo(() => {
        const needle = typed.toLowerCase();
        return needle ? options.filter((option) => option.name.toLowerCase().includes(needle)) : options;
    }, [options, typed]);

    const hasExactMatch = options.some((option) => option.name.toLowerCase() === typed.toLowerCase());
    const canCreate = Boolean(onCreate) && typed !== '' && !hasExactMatch;

    // Rows the keyboard moves through: the matches, then the "Add" row.
    const rows = canCreate ? [...filtered, null] : filtered;

    useEffect(() => {
        itemRefs.current[activeIndex]?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex]);

    const handleOpenChange = (next) => {
        setOpen(next);
        if (!next) {
            setQuery('');
            setCreateError('');
        } else {
            // Start on the current value so Enter keeps it.
            const index = options.findIndex((option) => String(option.id) === String(value));
            setActiveIndex(index >= 0 ? index : 0);
        }
    };

    const choose = (option) => {
        onChange(String(option.id));
        handleOpenChange(false);
    };

    const create = async () => {
        if (!canCreate || isCreating) {
            return;
        }

        setIsCreating(true);
        setCreateError('');

        try {
            const created = await onCreate(typed);
            choose(created);
        } catch (error) {
            setCreateError(error.payload?.errors?.name?.[0] || error.message || `Could not add this ${noun}.`);
        } finally {
            setIsCreating(false);
        }
    };

    const activate = (index) => {
        const row = rows[index];
        if (row === null) {
            create();
        } else if (row) {
            choose(row);
        }
    };

    const handleSearchKeyDown = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((index) => Math.min(index + 1, rows.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            activate(activeIndex);
        }
    };

    // Typing on the closed select opens it with that letter already in the search.
    const handleTriggerKeyDown = (event) => {
        if (event.key.length === 1 && event.key !== ' ' && !event.ctrlKey && !event.metaKey && !event.altKey) {
            event.preventDefault();
            handleOpenChange(true);
            setQuery(event.key);
            setActiveIndex(0);
        }
    };

    const optionId = (index) => `${listId}-option-${index}`;

    return (
        <PopoverPrimitive.Root open={open} onOpenChange={handleOpenChange}>
            <PopoverPrimitive.Trigger asChild>
                <button
                    id={id}
                    type="button"
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={open ? listId : undefined}
                    aria-invalid={invalid || undefined}
                    disabled={disabled}
                    onKeyDown={handleTriggerKeyDown}
                    className={cn(
                        'flex h-10 w-full items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 text-left text-sm outline-none transition',
                        'hover:border-slate-300 focus-visible:border-blue-500 focus-visible:ring-[3px] focus-visible:ring-blue-500/20',
                        'disabled:cursor-not-allowed disabled:opacity-50',
                        'data-[state=open]:border-blue-500 data-[state=open]:ring-[3px] data-[state=open]:ring-blue-500/20',
                        'aria-invalid:border-red-300 aria-invalid:focus-visible:ring-red-500/20',
                    )}
                >
                    <span className={cn('truncate', selected ? 'text-slate-800' : 'text-slate-400')}>
                        {selected ? selected.name : placeholder}
                    </span>
                    <ChevronDown className="h-4 w-4 shrink-0 text-slate-400" />
                </button>
            </PopoverPrimitive.Trigger>

            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    align="start"
                    sideOffset={6}
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        inputRef.current?.focus();
                    }}
                    className="z-50 w-(--radix-popover-trigger-width) min-w-64 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg shadow-slate-900/10 outline-none data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                >
                    <div className="flex items-center gap-2 border-b border-slate-100 px-3">
                        <Search className="h-4 w-4 shrink-0 text-slate-400" />
                        <input
                            ref={inputRef}
                            role="combobox"
                            aria-expanded="true"
                            aria-controls={listId}
                            aria-autocomplete="list"
                            aria-activedescendant={rows.length > 0 ? optionId(activeIndex) : undefined}
                            value={query}
                            maxLength={maxLength}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setActiveIndex(0);
                                setCreateError('');
                            }}
                            onKeyDown={handleSearchKeyDown}
                            placeholder={searchPlaceholder}
                            className="h-10 w-full bg-transparent text-sm text-slate-800 outline-none placeholder:text-slate-400"
                        />
                    </div>

                    <div id={listId} role="listbox" className="max-h-60 overflow-y-auto p-1">
                        {rows.length === 0 && (
                            <p className="px-3 py-6 text-center text-xs text-slate-400">
                                {typed ? 'No matches.' : emptyText}
                            </p>
                        )}

                        {rows.map((row, index) => {
                            const isActive = index === activeIndex;

                            if (row === null) {
                                return (
                                    <div
                                        key="__create"
                                        id={optionId(index)}
                                        ref={(node) => { itemRefs.current[index] = node; }}
                                        role="option"
                                        aria-selected={isActive}
                                        onMouseDown={(event) => event.preventDefault()}
                                        onMouseMove={() => setActiveIndex(index)}
                                        onClick={create}
                                        className={cn(
                                            'mt-1 flex cursor-pointer items-center gap-2 rounded-lg border-t border-slate-100 px-3 py-2 text-sm font-medium text-blue-600',
                                            isActive && 'bg-blue-50',
                                            isCreating && 'cursor-wait opacity-70',
                                        )}
                                    >
                                        {isCreating ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                                        <span className="truncate">
                                            {isCreating ? 'Adding' : 'Add'} new {noun} “{typed}”
                                        </span>
                                    </div>
                                );
                            }

                            const isSelected = String(row.id) === String(value);

                            return (
                                <div
                                    key={row.id}
                                    id={optionId(index)}
                                    ref={(node) => { itemRefs.current[index] = node; }}
                                    role="option"
                                    aria-selected={isSelected}
                                    onMouseDown={(event) => event.preventDefault()}
                                    onMouseMove={() => setActiveIndex(index)}
                                    onClick={() => choose(row)}
                                    className={cn(
                                        'flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm text-slate-700',
                                        isActive && 'bg-slate-100',
                                        isSelected && 'font-medium text-slate-900',
                                    )}
                                >
                                    <span className="truncate">{row.name}</span>
                                    {isSelected && <Check className="h-4 w-4 shrink-0 text-blue-600" />}
                                </div>
                            );
                        })}
                    </div>

                    {(onCreate || createError || footerHint) && (
                        <div className="border-t border-slate-100 bg-slate-50/70 px-3 py-2 text-[11px] text-slate-500">
                            {createError ? (
                                <span className="text-red-500">{createError}</span>
                            ) : onCreate ? (
                                <>Not in the list? Type the full name and choose “Add”.</>
                            ) : (
                                footerHint
                            )}
                        </div>
                    )}
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
