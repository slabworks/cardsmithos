import { Head, Link } from '@inertiajs/react';
import { Package, Plus, Search, X } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/empty-state';
import { Pagination } from '@/components/pagination';
import {
    sectionTabClassName,
    sectionTabListClassName,
} from '@/components/section-tabs';
import SubmissionsTable from '@/components/submissions/submissions-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { create, index } from '@/routes/submissions';
import type { Option, Paginated, SubmissionSummary } from '@/types';

type Props = {
    submissions: Paginated<SubmissionSummary>;
    filters: { status: string | null; search: string };
    statuses: Option[];
};

export default function SubmissionsIndex({
    submissions,
    filters,
    statuses,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { schedule, flush } = useDebouncedVisit();
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');
    const views = [
        { value: '', label: 'All submissions' },
        { value: 'open', label: 'Open' },
        ...statuses,
    ];
    const url = (term: string, selected: string) =>
        index.url(slug, {
            query: {
                search: term.trim() || undefined,
                status: selected || undefined,
            },
        });

    function clear() {
        setStatus('');
        setSearch('');
        flush(index.url(slug));
    }

    return (
        <>
            <Head title="Submissions" />
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Submissions
                    </h1>
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New submission
                        </Link>
                    </Button>
                </header>
                <div className="space-y-4">
                    <form
                        role="search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            flush(url(search, status));
                        }}
                        className="relative max-w-2xl"
                    >
                        <Search
                            aria-hidden="true"
                            className="text-muted-foreground pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2"
                        />
                        <Input
                            type="search"
                            aria-label="Find a submission"
                            maxLength={255}
                            name="search"
                            value={search}
                            placeholder="Search by #, customer, card, or tracking number"
                            className="bg-card h-12 pl-11 text-base shadow-sm"
                            onChange={(event) => {
                                const next = event.target.value;
                                setSearch(next);
                                schedule(url(next, status));
                            }}
                        />
                    </form>
                    <div
                        role="group"
                        aria-label="Filter by submission status"
                        className={sectionTabListClassName}
                    >
                        {views.map((view) => (
                            <button
                                key={view.value}
                                type="button"
                                className={sectionTabClassName(
                                    status === view.value,
                                )}
                                aria-pressed={status === view.value}
                                onClick={() => {
                                    setStatus(view.value);
                                    flush(url(search, view.value));
                                }}
                            >
                                {view.label}
                            </button>
                        ))}
                    </div>
                </div>
                <section className="space-y-3">
                    <div className="flex min-h-7 items-center justify-between gap-3">
                        <p
                            role="status"
                            className="text-muted-foreground text-sm"
                        >
                            {submissions.total}{' '}
                            {submissions.total === 1
                                ? 'submission'
                                : 'submissions'}
                        </p>
                        {Boolean(search || status) && (
                            <Button variant="ghost" size="sm" onClick={clear}>
                                <X /> Clear filters
                            </Button>
                        )}
                    </div>
                    {submissions.data.length > 0 ? (
                        <SubmissionsTable
                            submissions={submissions.data}
                            slug={slug}
                        />
                    ) : (
                        <EmptyState
                            icon={Package}
                            title={
                                filters.search || filters.status
                                    ? 'No matching submissions'
                                    : 'No submissions yet'
                            }
                            description={
                                filters.search || filters.status
                                    ? 'Try another name, number, or status.'
                                    : 'Create a submission when a batch of cards arrives.'
                            }
                            action={
                                filters.search || filters.status ? (
                                    <Button variant="outline" onClick={clear}>
                                        Show all submissions
                                    </Button>
                                ) : (
                                    <Button asChild>
                                        <Link href={create(slug)}>
                                            New submission
                                        </Link>
                                    </Button>
                                )
                            }
                        />
                    )}
                </section>
                <Pagination paginator={submissions} />
            </div>
        </>
    );
}
SubmissionsIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
    ],
});
