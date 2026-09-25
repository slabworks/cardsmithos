import { Form, Head, Link } from '@inertiajs/react';
import { FileSignature, Plus, Search } from 'lucide-react';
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
import { formatDate } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { create, index, show } from '@/routes/waivers';
import type { Option, Paginated, Waiver } from '@/types';

type Props = {
    waivers: Paginated<Waiver>;
    filters: { status: string | null; packageCode: string | null };
    statuses: Option[];
};

export default function WaiversIndex({ waivers, filters, statuses }: Props) {
    const slug = useCurrentTeamSlug();
    const filtering = Boolean(filters.status || filters.packageCode);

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

                <Form
                    {...index.form.get(slug)}
                    className="flex flex-wrap items-center gap-2"
                    options={{ preserveState: true, replace: true }}
                >
                    <div className="w-44">
                        <NativeSelect
                            name="status"
                            defaultValue={filters.status ?? ''}
                            aria-label="Status"
                        >
                            <option value="">All waivers</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="relative w-56">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            name="package_code"
                            defaultValue={filters.packageCode ?? ''}
                            placeholder="Package code"
                            aria-label="Package code"
                            className="pl-9 font-mono uppercase"
                        />
                    </div>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </Form>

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
