import { Form, Head, Link } from '@inertiajs/react';
import { FileSignature, Package, Plus, Search } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import TableOpenCell from '@/components/table-open-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { create, index, show } from '@/routes/submissions';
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
    const filtering = Boolean(filters.status || filters.search);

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

                <Form
                    {...index.form.get(slug)}
                    className="flex flex-wrap items-center gap-2"
                    options={{ preserveState: true, replace: true }}
                >
                    <div className="relative w-full max-w-xs">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            name="search"
                            defaultValue={filters.search}
                            placeholder="Customer name"
                            className="pl-9"
                        />
                    </div>
                    <div className="w-44">
                        <NativeSelect
                            name="status"
                            defaultValue={filters.status ?? ''}
                            aria-label="Status"
                        >
                            <option value="">All statuses</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                    {filtering ? (
                        <Button variant="ghost" asChild>
                            <Link href={index(slug)}>Clear</Link>
                        </Button>
                    ) : null}
                </Form>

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
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>#</TableHead>
                                    <TableHead>Customer</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Waiver</TableHead>
                                    <TableHead className="text-right">
                                        Cards
                                    </TableHead>
                                    <TableHead>Created</TableHead>
                                    <TableHead className="w-24">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {submissions.data.map((submission) => (
                                    <ClickableTableRow
                                        key={submission.id}
                                        href={show([slug, submission.id])}
                                    >
                                        <TableCell>
                                            <Link
                                                href={show([
                                                    slug,
                                                    submission.id,
                                                ])}
                                                className="font-medium hover:underline"
                                            >
                                                #{submission.id}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {submission.customer?.name ?? '—'}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                color={submission.statusColor}
                                            >
                                                {submission.statusLabel}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell>
                                            {submission.waiverSigned ? (
                                                <Badge variant="secondary">
                                                    Signed
                                                </Badge>
                                            ) : (
                                                <Badge
                                                    variant="outline"
                                                    className="text-amber-700 dark:text-amber-300"
                                                >
                                                    <FileSignature />
                                                    Awaiting signature
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {submission.cardsCount}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(submission.createdAt)}
                                        </TableCell>
                                        <TableOpenCell
                                            href={show([slug, submission.id])}
                                        />
                                    </ClickableTableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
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
