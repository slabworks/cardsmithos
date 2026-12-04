import { Head, Link, router } from '@inertiajs/react';
import { Pagination } from '@/components/pagination';
import { useRef, useState } from 'react';
import { RepairCardSearch } from '@/components/repair-card-search';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import * as bible from '@/routes/repair-bible';
import type { Paginated } from '@/types';

export type BibleSet = { id: number; name: string; context: string };
export type BibleCard = {
    id: number;
    name: string;
    number: string | null;
    set: BibleSet;
};

export default function Index({
    q,
    sets,
    setOptions,
    selectedSetId,
}: {
    q: string;
    setOptions: (BibleSet & { code: string | null })[];
    selectedSetId: number | null;
    sets: Paginated<
        BibleSet & {
            entryCount: number;
            logoUrl: string | null;
            symbolUrl: string | null;
        }
    >;
}) {
    const [query, setCardQuery] = useState(q);
    const [setId, setSetId] = useState(selectedSetId);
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
        setSetId(id);
        if (dropdown.current) dropdown.current.open = false;
        setSetQuery('');
    }
    return (
        <div className="space-y-8">
            <Head title="Repair bible" />
            <header className="space-y-2">
                <h1 className="text-3xl font-semibold">Repair bible</h1>
                <p className="text-muted-foreground">
                    Browse repair attempts by set. Search for a card or
                    collector number to find its set.
                </p>
            </header>
            <form
                action={bible.index.url()}
                className="flex flex-col gap-3 sm:flex-row sm:items-start"
            >
                <RepairCardSearch
                    label="Card name or collector number"
                    placeholder="e.g. Mew or 123"
                    setId={setId}
                    name="q"
                    query={query}
                    onQuery={setCardQuery}
                    onSelect={(card) => router.visit(bible.set(card.set.id))}
                />
                <div className="sm:w-64">
                    <span id="set-filter-label">Set</span>
                    <input type="hidden" name="set_id" value={setId ?? ''} />
                    <details
                        ref={dropdown}
                        className="relative"
                        onToggle={(event) => {
                            if (!event.currentTarget.open) setSetQuery('');
                        }}
                    >
                        <summary
                            aria-labelledby="set-filter-label set-filter-value"
                            className="flex h-9 w-full cursor-pointer items-center justify-between rounded-md border px-3 text-sm"
                        >
                            <span id="set-filter-value" className="truncate">
                                {selected?.name ?? 'All sets'}
                            </span>
                            <span aria-hidden="true">▾</span>
                        </summary>
                        <div
                            className="bg-popover absolute z-10 mt-1 w-full space-y-2 rounded-md border p-2 shadow-md"
                            onKeyDown={(event) => {
                                if (
                                    event.key === 'Escape' &&
                                    dropdown.current
                                ) {
                                    dropdown.current.open = false;
                                    dropdown.current
                                        .querySelector('summary')
                                        ?.focus();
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
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="w-full justify-start"
                                    onClick={() => selectSet(null)}
                                >
                                    All sets
                                </Button>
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
                                    <p className="p-2 text-sm">
                                        No matching sets.
                                    </p>
                                )}
                            </div>
                        </div>
                    </details>
                </div>
                <Button className="sm:mt-6">Search</Button>
            </form>
            <section>
                <h2 className="mb-3 text-xl font-semibold">Sets</h2>
                {sets.data.map((set) => (
                    <Link
                        key={set.id}
                        className="flex items-center gap-4 border-t py-3 hover:underline"
                        href={bible.set(set.id)}
                    >
                        {(set.logoUrl || set.symbolUrl) && (
                            <img
                                alt=""
                                loading="lazy"
                                width={96}
                                height={48}
                                className="h-12 w-24 shrink-0 object-contain"
                                src={set.logoUrl ?? set.symbolUrl ?? undefined}
                                onError={(event) => {
                                    const image = event.currentTarget;
                                    if (
                                        set.symbolUrl &&
                                        image.getAttribute('src') !==
                                            set.symbolUrl
                                    )
                                        image.src = set.symbolUrl;
                                    else image.hidden = true;
                                }}
                            />
                        )}
                        <div>
                            <strong>{set.name}</strong>{' '}
                            <span className="text-muted-foreground text-sm whitespace-nowrap">
                                ({set.entryCount}{' '}
                                {set.entryCount === 1 ? 'entry' : 'entries'})
                            </span>
                            <div className="text-muted-foreground text-sm">
                                {set.context}
                            </div>
                        </div>
                    </Link>
                ))}
                {!sets.total && <p>No matching sets.</p>}
                <Pagination paginator={sets} />
            </section>
        </div>
    );
}
