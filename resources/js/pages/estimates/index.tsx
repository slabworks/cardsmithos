import { Form, Head, Link, usePage } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import { show as inquiryShow } from '@/routes/inquiries';
import { show as waiverShow } from '@/routes/waivers';
import type { Paginated } from '@/types';
import type { EstimateSummary } from '@/types/estimate';

type Props = {
    estimates: Paginated<EstimateSummary>;
    awaitingIntake: boolean;
    search: string;
};

export default function EstimatesIndex({
    estimates,
    awaitingIntake,
    search,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { inquiriesEnabled } = usePage().props;

    return (
        <>
            <Head title="Estimates" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Estimates"
                        description="Set repair fees and send estimates to customers for approval."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New estimate
                        </Link>
                    </Button>
                </div>
                <div className="space-y-3">
                    <Form
                        {...index.form(slug)}
                        role="search"
                        className="flex max-w-xl gap-2"
                    >
                        {awaitingIntake && (
                            <input type="hidden" name="view" value="intake" />
                        )}
                        <Input
                            key={search}
                            type="search"
                            name="search"
                            aria-label="Find an estimate"
                            placeholder="Estimate #, customer name, or email"
                            defaultValue={search}
                            maxLength={255}
                        />
                        <Button type="submit" variant="outline">
                            Find
                        </Button>
                    </Form>
                    <nav
                        aria-label="Estimate views"
                        className="flex flex-wrap gap-2"
                    >
                        <Button
                            size="sm"
                            variant={awaitingIntake ? 'outline' : 'default'}
                            asChild
                        >
                            <Link
                                href={index(slug, {
                                    query: { search: search || undefined },
                                })}
                                aria-current={
                                    !awaitingIntake ? 'page' : undefined
                                }
                            >
                                All estimates
                            </Link>
                        </Button>
                        <Button
                            size="sm"
                            variant={awaitingIntake ? 'default' : 'outline'}
                            asChild
                        >
                            <Link
                                href={index(slug, {
                                    query: {
                                        view: 'intake',
                                        search: search || undefined,
                                    },
                                })}
                                aria-current={
                                    awaitingIntake ? 'page' : undefined
                                }
                            >
                                Approved for intake
                            </Link>
                        </Button>
                    </nav>
                </div>
                {estimates.data.length === 0 && (awaitingIntake || search) ? (
                    <EmptyState
                        icon={FileText}
                        title={
                            search
                                ? 'No matching estimates'
                                : 'No approved estimates awaiting intake'
                        }
                        description={
                            search
                                ? 'Try another customer or estimate number.'
                                : 'Estimates appear here when a customer approves at least one card and the shop has yet to start a submission.'
                        }
                        action={
                            <Button variant="outline" asChild>
                                <Link href={index(slug)}>
                                    Show all estimates
                                </Link>
                            </Button>
                        }
                    />
                ) : estimates.data.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title="No estimates yet"
                        description="Start with the customer’s name or handle, then add cards and prices."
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
                                        <TableHead>
                                            {inquiriesEnabled
                                                ? 'Source'
                                                : 'Waiver'}
                                        </TableHead>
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
                                                <Link
                                                    href={show([
                                                        slug,
                                                        estimate.id,
                                                    ])}
                                                    className="font-medium hover:underline"
                                                >
                                                    #{estimate.id} ·{' '}
                                                    {estimate.customerName}
                                                </Link>
                                                {estimate.customerEmail && (
                                                    <p className="text-muted-foreground text-sm">
                                                        {estimate.customerEmail}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {estimate.waiverId ? (
                                                    <Link
                                                        href={waiverShow([
                                                            slug,
                                                            estimate.waiverId,
                                                        ])}
                                                        className="underline"
                                                    >
                                                        Waiver #
                                                        {estimate.waiverId}
                                                    </Link>
                                                ) : inquiriesEnabled &&
                                                  estimate.inquiryId ? (
                                                    <Link
                                                        href={inquiryShow([
                                                            slug,
                                                            estimate.inquiryId,
                                                        ])}
                                                        className="underline"
                                                    >
                                                        Inquiry #
                                                        {estimate.inquiryId}
                                                    </Link>
                                                ) : (
                                                    'No waiver linked'
                                                )}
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
