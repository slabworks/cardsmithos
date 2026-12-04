import { useId, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import type { BibleSet } from '@/pages/repair-bible/index';
export type SetOption = BibleSet & { code: string | null };
export function RepairSetPicker({
    setOptions,
    setId,
    onSelect,
    allowAll = false,
    inline = false,
    name,
}: {
    setOptions: SetOption[];
    setId: number | null;
    onSelect: (id: number | null) => void;
    allowAll?: boolean;
    inline?: boolean;
    name?: string;
}) {
    const labelId = useId();
    const valueId = useId();
    const dropdown = useRef<HTMLDetailsElement>(null);
    const [setQuery, setSetQuery] = useState('');
    const selected = setOptions.find((option) => option.id === setId);
    const options = setOptions.filter((option) =>
        [option.name, option.code, option.context]
            .join(' ')
            .toLowerCase()
            .includes(setQuery.trim().toLowerCase()),
    );
    function selectSet(id: number | null) {
        onSelect(id);
        if (dropdown.current) dropdown.current.open = false;
        setSetQuery('');
    }
    return (
        <div className="min-w-0">
            <span id={labelId}>Set</span>
            <input type="hidden" name={name} value={setId ?? ''} />
            <details
                ref={dropdown}
                className="relative"
                onToggle={(event) => {
                    if (!event.currentTarget.open) setSetQuery('');
                }}
            >
                <summary
                    aria-labelledby={labelId + ' ' + valueId}
                    className="flex h-9 w-full cursor-pointer items-center justify-between rounded-md border px-3 text-sm"
                >
                    <span id={valueId} className="truncate">
                        {selected?.name ??
                            (allowAll ? 'All sets' : 'Choose a set')}
                    </span>
                    <span aria-hidden="true">▾</span>
                </summary>
                <div
                    className={`bg-popover mt-1 w-full space-y-2 rounded-md border p-2 shadow-md ${inline ? '' : 'absolute z-10'}`}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape' && dropdown.current) {
                            dropdown.current.open = false;
                            dropdown.current.querySelector('summary')?.focus();
                        }
                        if (
                            event.key === 'Enter' &&
                            event.target instanceof HTMLInputElement
                        )
                            event.preventDefault();
                    }}
                >
                    <Input
                        aria-label="Search sets"
                        placeholder="Search sets by name or code"
                        value={setQuery}
                        onChange={(e) => setSetQuery(e.target.value)}
                    />
                    <div className="max-h-64 overflow-y-auto">
                        {allowAll && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="w-full justify-start"
                                onClick={() => selectSet(null)}
                            >
                                All sets
                            </Button>
                        )}
                        {options.map((option) => (
                            <button
                                type="button"
                                key={option.id}
                                aria-pressed={option.id === setId}
                                className="hover:bg-muted focus:bg-muted block w-full rounded-md px-3 py-2 text-left text-sm"
                                onClick={() => selectSet(option.id)}
                            >
                                <strong>{option.name}</strong>
                                <span className="text-muted-foreground block text-xs">
                                    {option.context}
                                </span>
                            </button>
                        ))}
                        {!options.length && (
                            <p className="p-2 text-sm">No matching sets.</p>
                        )}
                    </div>
                </div>
            </details>
        </div>
    );
}
