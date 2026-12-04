import { Deferred, Head, Link } from '@inertiajs/react';
import { RepairBadges } from '@/components/repair-badges';
import {
    PublishAttempt,
    type DamageOption,
} from '@/components/publish-repair-attempt';
import type { SetOption } from '@/components/repair-set-picker';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import * as bible from '@/routes/repair-bible';
import type { Paginated } from '@/types';
import type { BibleSet } from './index';
type Attempt = {
    id: number;
    title: string;
    author: string;
    status: string | null;
    damageLabels: string[];
    cardName: string | null;
    number: string | null;
};

export default function Listing({
    summary,
    damage,
    sort,
    damageCounts,
    allDamageCount,
    damageOptions,
    setOptions,
    status,
    set,
    attempts,
}: {
    status: string;
    damage: string;
    sort: string;
    damageCounts: Record<string, number>;
    allDamageCount: number;
    damageOptions: DamageOption[];
    setOptions: SetOption[];
    summary?: { label: string; text: string } | null;
    set: BibleSet;
    attempts: Paginated<Attempt>;
}) {
    const title = set.name;
    return (
        <div className="space-y-6">
            <Head title={title} />
            <Link className="underline" href={bible.index()}>
                Repair bible
            </Link>
            <header>
                <h1 className="text-3xl font-semibold">{title}</h1>
                <p className="text-muted-foreground">{set.context}</p>
            </header>
            <PublishAttempt
                setOptions={setOptions}
                initialSetId={set.id}
                damageOptions={damageOptions}
            />
            {!status && !damage && attempts.total > 0 && (
                <Deferred
                    data="summary"
                    fallback={
                        <div
                            role="status"
                            className="text-muted-foreground animate-pulse"
                        >
                            Loading set summary…
                        </div>
                    }
                >
                    {summary && (
                        <section className="space-y-2 rounded-lg border p-4">
                            <h2 className="font-semibold">{summary.label}</h2>
                            <p className="whitespace-pre-line">
                                {summary.text}
                            </p>
                        </section>
                    )}
                </Deferred>
            )}
            <section>
                <h2 className="mb-3 text-xl font-semibold">
                    Repair attempts ({attempts.total})
                </h2>
                <form
                    action={bible.set.url(set.id)}
                    className="mb-4 flex flex-wrap items-end gap-2"
                >
                    <label>
                        Filter by result
                        <select
                            name="status"
                            defaultValue={status}
                            className="bg-background block rounded-md border p-2"
                        >
                            <option value="">All results</option>
                            <option value="success">Success</option>
                            <option value="failure">Failure</option>
                        </select>
                    </label>
                    <label>
                        Filter by damage
                        <select
                            name="damage"
                            defaultValue={damage}
                            className="bg-background block rounded-md border p-2"
                        >
                            <option value="">
                                All damage types ({allDamageCount})
                            </option>
                            {damageOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label} ({damageCounts[option.value]}
                                    )
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Sort by
                        <select
                            name="sort"
                            defaultValue={sort}
                            className="bg-background block rounded-md border p-2"
                        >
                            <option value="newest">Newest first</option>
                            <option value="damage">Damage type (A–Z)</option>
                        </select>
                    </label>
                    <Button type="submit" variant="outline">
                        Apply
                    </Button>
                    <Button asChild variant="ghost">
                        <Link href={bible.set(set.id)} preserveScroll>
                            Reset
                        </Link>
                    </Button>
                </form>
                {attempts.data.map((attempt) => (
                    <Link
                        className="block border-t py-3 hover:underline"
                        key={attempt.id}
                        href={bible.show(attempt.id)}
                    >
                        <strong>{attempt.title}</strong>
                        <RepairBadges {...attempt} />
                        <div className="text-muted-foreground text-sm">
                            {attempt.cardName ?? 'Set-wide'} {attempt.number} ·{' '}
                            {attempt.author}
                        </div>
                    </Link>
                ))}
                {!attempts.total && (
                    <p>
                        {status || damage
                            ? 'No attempts match these filters.'
                            : 'No attempts have been published for this set yet.'}
                    </p>
                )}
                <Pagination paginator={attempts} />
            </section>
        </div>
    );
}
