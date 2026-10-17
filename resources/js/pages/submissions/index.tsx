import { Head, Link } from '@inertiajs/react';
import { Package, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import SubmissionsTable from '@/components/submissions/submissions-table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { create, index } from '@/routes/submissions';
import type { Option, Paginated, SubmissionSummary } from '@/types';

type Props = {
    submissions: Paginated<SubmissionSummary>;
    filters: { status: string | null; search: string };
    statuses: Option[];
};

function submissionsUrl(
    slug: string,
    next: { search?: string; status?: string },
): string {
    return index.url(slug, {
        query: {
            ...(next.search ? { search: next.search } : {}),
            ...(next.status ? { status: next.status } : {}),
        },
    });
}

export default function SubmissionsIndex({
    submissions,
    filters,
    statuses,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { schedule, flush } = useDebouncedVisit();
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');
    const filtering = Boolean(status || search);

    return (
        <>
            <Head title="Submissions" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Submissions"
                        description="Each batch of cards a customer sends in."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New submission
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="relative w-full max-w-xs">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            name="search"
                            value={search}
                            placeholder="Customer name"
                            className="pl-9"
                            onChange={(event) => {
                                const next = event.target.value;
                                setSearch(next);
                                schedule(
                                    submissionsUrl(slug, {
                                        search: next,
                                        status,
                                    }),
                                );
                            }}
                        />
                    </div>
                    <div className="w-44">
                        <NativeSelect
                            name="status"
                            value={status}
                            aria-label="Status"
                            onChange={(event) => {
                                const next = event.target.value;
                                setStatus(next);
                                flush(
                                    submissionsUrl(slug, {
                                        search,
                                        status: next,
                                    }),
                                );
                            }}
                        >
                            <option value="">All statuses</option>
                            {statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    {filtering ? (
                        <Button variant="ghost" asChild>
                            <Link href={index(slug)}>Clear</Link>
                        </Button>
                    ) : null}
                </div>

                {submissions.data.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title={
                            filtering
                                ? 'No submissions match'
                                : 'No submissions yet'
                        }
                        description={
                            filtering
                                ? 'Try different filters.'
                                : 'Create one when a customer sends cards in.'
                        }
                        action={
                            !filtering ? (
                                <Button asChild>
                                    <Link href={create(slug)}>
                                        <Plus /> New submission
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <SubmissionsTable
                        submissions={submissions.data}
                        slug={slug}
                    />
                )}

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
