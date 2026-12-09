import { Head, Link, router } from '@inertiajs/react';
import { Pagination } from '@/components/pagination';
import { useState } from 'react';
import { RepairCardSearch } from '@/components/repair-card-search';
import {
    RepairSetPicker,
    type SetOption,
} from '@/components/repair-set-picker';
import {
    PublishAttempt,
    type DamageOption,
    type WorksheetDraft,
} from '@/components/publish-repair-attempt';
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
    draft,
    q,
    sets,
    setOptions,
    selectedSetId,
    hasEntries,
    damageOptions,
}: {
    draft?: WorksheetDraft | null;
    q: string;
    setOptions: SetOption[];
    damageOptions: DamageOption[];
    selectedSetId: number | null;
    hasEntries: boolean;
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
    return (
        <div className="space-y-8">
            <Head title="Repairs" />
            <header className="space-y-2">
                <h1 className="text-3xl font-semibold">Repairs</h1>
                <p className="text-muted-foreground">
                    Browse repair attempts by set. Search for a card or
                    collector number to find its set.
                </p>
                <Link
                    className="block text-sm underline"
                    href={bible.calculator()}
                >
                    Hydration and drying calculator
                </Link>
                <a
                    className="block text-sm underline"
                    href={bible.measurements.url()}
                >
                    Download shared measurements (CSV)
                </a>
                <PublishAttempt
                    draft={draft}
                    setOptions={setOptions}
                    damageOptions={damageOptions}
                />
            </header>
            <form
                action={bible.index.url()}
                className="flex flex-col gap-3 sm:flex-row sm:items-start"
            >
                <RepairCardSearch
                    label="Card name or collector number"
                    placeholder="e.g. Mew or 123"
                    setId={setId}
                    hasEntries={hasEntries}
                    name="q"
                    query={query}
                    onQuery={setCardQuery}
                    onSelect={(card) => router.visit(bible.set(card.set.id))}
                />
                <div className="sm:w-64">
                    <RepairSetPicker
                        allowAll
                        name="set_id"
                        setOptions={setOptions}
                        setId={setId}
                        onSelect={setSetId}
                    />
                </div>
                <label className="flex h-9 shrink-0 items-center gap-2 text-sm sm:mt-6">
                    <input
                        type="checkbox"
                        name="has_entries"
                        value="1"
                        defaultChecked={hasEntries}
                        onChange={(event) =>
                            event.currentTarget.form?.requestSubmit()
                        }
                    />
                    Has Entries
                </label>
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
