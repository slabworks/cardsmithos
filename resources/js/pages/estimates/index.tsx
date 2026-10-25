import { Head, Link } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { create, index, show } from '@/routes/estimates';
import { show as waiverShow } from '@/routes/waivers';
import type { Paginated } from '@/types';
import type { EstimateSummary } from '@/types/estimate';

type Props = { estimates: Paginated<EstimateSummary> };

export default function EstimatesIndex({ estimates }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Estimates" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Estimates"
                        description="Quote a fee for each card and send it to the customer who signed the waiver."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New estimate
                        </Link>
                    </Button>
                </div>
                {estimates.data.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title="No estimates yet"
                        description="Create an estimate from a signed waiver, add the cards, and email it to the signer."
                        action={
                            <Button asChild>
                                <Link href={create(slug)}>
                                    <Plus /> New estimate
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <>
                        <div className="rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Customer</TableHead>
                                        <TableHead>Waiver</TableHead>
                                        <TableHead>Cards</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Updated</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {estimates.data.map((estimate) => (
                                        <ClickableTableRow
                                            key={estimate.id}
                                            href={show([slug, estimate.id])}
                                        >
                                            <TableCell>
                                                <p className="font-medium">
                                                    {estimate.customerName}
                                                </p>
                                                <p className="text-muted-foreground text-sm">
                                                    {estimate.customerEmail}
                                                </p>
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={waiverShow([
                                                        slug,
                                                        estimate.waiverId,
                                                    ])}
                                                    className="underline"
                                                >
                                                    Waiver #{estimate.waiverId}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                {estimate.cardsCount}
                                            </TableCell>
                                            <TableCell>
                                                {estimate.statusLabel}
                                                {estimate.totalCents !==
                                                null ? (
                                                    <span className="text-muted-foreground block text-sm">
                                                        {formatMoney(
                                                            estimate.totalCents /
                                                                100,
                                                            estimate.currency,
                                                        )}{' '}
                                                        approved
                                                    </span>
                                                ) : null}
                                            </TableCell>
                                            <TableCell>
                                                {formatDate(estimate.updatedAt)}
                                            </TableCell>
                                        </ClickableTableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination paginator={estimates} />
                    </>
                )}
            </div>
        </>
    );
}

EstimatesIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Estimates', href: index(props.currentTeam.slug) }],
});
