import { RepairBadges } from '@/components/repair-badges';
import { Deferred, Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { RepairCardSearch } from '@/components/repair-card-search';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { Pagination } from '@/components/pagination';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import * as bible from '@/routes/repair-bible';
import type { Paginated } from '@/types';
import type { BibleSet, BibleCard } from './index';

type Attempt = {
    id: number;
    title: string;
    author: string;
    status: string | null;
    damageLabels: string[];
    cardName: string | null;
    number: string | null;
};

type DamageOption = { value: string; label: string };
function PublishAttempt({
    set,
    damageOptions,
}: {
    set: BibleSet;
    damageOptions: DamageOption[];
}) {
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<BibleCard | null>(null);
    return (
        <Dialog
            onOpenChange={() => {
                setSelected(null);
                setQuery('');
            }}
        >
            <DialogTrigger asChild>
                <Button>Share a repair attempt</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Share a repair attempt</DialogTitle>
                    <DialogDescription>
                        Publish for {selected?.set.name ?? set.name}. Select a
                        card to record a specific printing.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(selected
                        ? bible.store.form(selected.id)
                        : bible.publish.form(set.id))}
                    className="mt-4 grid max-w-2xl gap-4"
                >
                    {({ errors, processing, progress }) => (
                        <>
                            {selected ? (
                                <div>
                                    <strong>
                                        {selected.name} {selected.number}
                                    </strong>
                                    <p>
                                        {selected.set.name} ·{' '}
                                        {selected.set.context}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setSelected(null)}
                                    >
                                        Change card
                                    </Button>
                                </div>
                            ) : (
                                <RepairCardSearch
                                    label="Card (optional)"
                                    query={query}
                                    onQuery={setQuery}
                                    onSelect={(card) => {
                                        setSelected(card);
                                        setQuery('');
                                    }}
                                />
                            )}
                            <label>
                                Title
                                <Input name="title" required maxLength={180} />
                            </label>
                            <fieldset>
                                <legend>Damage badges</legend>
                                <div className="mt-1 flex flex-wrap gap-2">
                                    {damageOptions.map((option) => (
                                        <label
                                            key={option.value}
                                            className="has-checked:bg-accent cursor-pointer rounded-md border px-2 py-1 text-sm"
                                        >
                                            <input
                                                className="mr-1"
                                                type="checkbox"
                                                name="damage_tags[]"
                                                value={option.value}
                                            />
                                            {option.label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <label>
                                Observed damage
                                <Textarea
                                    name="observed_damage"
                                    maxLength={3000}
                                    placeholder="Describe the damage before repair"
                                />
                            </label>
                            <label>
                                Tools, materials, and settings
                                <Textarea name="materials" maxLength={3000} />
                            </label>
                            <label>
                                What did you try? (Markdown supported)
                                <Textarea
                                    name="body"
                                    rows={7}
                                    required
                                    maxLength={30000}
                                />
                            </label>
                            <label>
                                Result
                                <select
                                    name="status"
                                    defaultValue=""
                                    className="bg-background block w-full rounded-md border p-2"
                                >
                                    <option value="">Unreported</option>
                                    <option value="success">Success</option>
                                    <option value="failure">Failure</option>
                                </select>
                            </label>
                            <label>
                                Outcome notes
                                <Textarea name="outcome" maxLength={3000} />
                            </label>
                            <label>
                                Photos and videos
                                <Input
                                    type="file"
                                    multiple
                                    name="attachments[]"
                                    accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                                />
                                <span className="text-muted-foreground text-sm">
                                    Up to 6 files, 10 MB each.
                                </span>
                            </label>
                            {Object.entries(errors).map(([key, message]) => (
                                <p
                                    key={key}
                                    role="alert"
                                    className="text-destructive"
                                >
                                    {message}
                                </p>
                            ))}
                            {progress && (
                                <progress
                                    aria-label="Uploading attachments"
                                    max={100}
                                    value={progress.percentage}
                                />
                            )}
                            <Button
                                className="justify-self-start"
                                disabled={
                                    processing || (!selected && !!query.trim())
                                }
                            >
                                Publish public attempt
                            </Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function Listing({
    summary,
    damage,
    sort,
    damageCounts,
    allDamageCount,
    damageOptions,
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
    summary?: { label: string; text: string } | null;
    set: BibleSet;
    attempts: Paginated<Attempt>;
}) {
    const { auth } = usePage().props;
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
            {auth.user ? (
                <PublishAttempt damageOptions={damageOptions} set={set} />
            ) : (
                <Link className="underline" href={login()}>
                    Log in to share a repair attempt
                </Link>
            )}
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
