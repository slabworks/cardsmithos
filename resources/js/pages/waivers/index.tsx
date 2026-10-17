import { Head, Link } from '@inertiajs/react';
import { FileSignature, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import TableOpenCell from '@/components/table-open-cell';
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
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { formatDate } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { create, index, show } from '@/routes/waivers';
import type { Option, Paginated, Waiver } from '@/types';

type Props = {
    waivers: Paginated<Waiver>;
    filters: { status: string | null; search: string | null };
    statuses: Option[];
};

function waiversUrl(
    slug: string,
    next: { status?: string; search?: string },
): string {
    return index.url(slug, {
        query: {
            ...(next.status ? { status: next.status } : {}),
            ...(next.search ? { search: next.search } : {}),
        },
    });
}

export default function WaiversIndex({ waivers, filters, statuses }: Props) {
    const slug = useCurrentTeamSlug();
    const { schedule, flush } = useDebouncedVisit();
    const [status, setStatus] = useState(filters.status ?? '');
    const [search, setSearch] = useState(filters.search ?? '');
    const filtering = Boolean(status || search);

    return (
        <>
            <Head title="Waivers" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Waivers"
                        description="Send a signing link first. Assign it to a customer when they come through."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New waiver
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="w-44">
                        <NativeSelect
                            name="status"
                            value={status}
                            aria-label="Status"
                            onChange={(event) => {
                                const next = event.target.value;
                                setStatus(next);
                                flush(
                                    waiversUrl(slug, {
                                        status: next,
                                        search,
                                    }),
                                );
                            }}
                        >
                            <option value="">All waivers</option>
                            {statuses.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="relative w-72">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            name="search"
                            value={search}
                            placeholder="Name or package code"
                            aria-label="Search name or package code"
                            className="pl-9"
                            onChange={(event) => {
                                const next = event.target.value;
                                setSearch(next);
                                schedule(
                                    waiversUrl(slug, {
                                        status,
                                        search: next,
                                    }),
                                );
                            }}
                        />
                    </div>
                    {filtering ? (
                        <Button variant="ghost" asChild>
                            <Link href={index(slug)}>Clear</Link>
                        </Button>
                    ) : null}
                </div>

                {waivers.data.length === 0 ? (
                    <EmptyState
                        icon={FileSignature}
                        title={
                            filtering ? 'No waivers match' : 'No waivers yet'
                        }
                        description={
                            filtering
                                ? 'Try a different filter.'
                                : 'Issue a link before cards arrive. Ghosted links stay here, not on submissions.'
                        }
                        action={
                            !filtering ? (
                                <Button asChild>
                                    <Link href={create(slug)}>
                                        <Plus /> New waiver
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
                                    <TableHead>Status</TableHead>
                                    <TableHead>Customer</TableHead>
                                    <TableHead>Signer</TableHead>
                                    <TableHead>Package code</TableHead>
                                    <TableHead>Expires</TableHead>
                                    <TableHead>Created</TableHead>
                                    <TableHead className="w-24">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {waivers.data.map((waiver) => (
                                    <ClickableTableRow
                                        key={waiver.id}
                                        href={show([slug, waiver.id])}
                                    >
                                        <TableCell>
                                            <Link
                                                href={show([slug, waiver.id])}
                                                className="inline-flex"
                                            >
                                                <StatusBadge
                                                    color={waiver.statusColor}
                                                >
                                                    {waiver.statusLabel}
                                                </StatusBadge>
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {waiver.customer ? (
                                                <Link
                                                    href={showCustomer([
                                                        slug,
                                                        waiver.customer.id,
                                                    ])}
                                                    className="hover:underline"
                                                >
                                                    {waiver.customer.name}
                                                </Link>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Unassigned
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {waiver.signerName ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground font-mono">
                                            {waiver.packageCode ?? '—'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(waiver.expiresAt)}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(waiver.createdAt)}
                                        </TableCell>
                                        <TableOpenCell
                                            href={show([slug, waiver.id])}
                                        />
                                    </ClickableTableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <Pagination paginator={waivers} />
            </div>
        </>
    );
}

WaiversIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Waivers', href: index(props.currentTeam.slug) }],
});
