import { Head, Link } from '@inertiajs/react';
import { FileSignature, Package, Pencil, Plus } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import TableOpenCell from '@/components/table-open-cell';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { edit, index, show } from '@/routes/customers';
import { index as communications } from '@/routes/customers/communications';
import {
    create as createSubmission,
    show as showSubmission,
} from '@/routes/submissions';
import { create as createWaiver, show as showWaiver } from '@/routes/waivers';
import type { Customer, Paginated, StatusColor } from '@/types';

type SubmissionRow = {
    id: number;
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    cardsCount: number;
    createdAt: string | null;
};

type WaiverRow = {
    id: number;
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    isSigned: boolean;
    signedAt: string | null;
    signerName: string | null;
    expiresAt: string;
    createdAt: string | null;
};

type Props = {
    customer: Customer;
    waivers: WaiverRow[];
    submissions: Paginated<SubmissionRow>;
};

function Detail({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex justify-between gap-4 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right">{value ?? '—'}</dd>
        </div>
    );
}

export default function CustomersShow({
    customer,
    waivers,
    submissions,
}: Props) {
    const slug = useCurrentTeamSlug();
    const signedWaiver = waivers.find((waiver) => waiver.isSigned);

    const address = [
        customer.address_line,
        [customer.address_city, customer.address_region]
            .filter(Boolean)
            .join(', '),
        [customer.address_postal_code, customer.address_country]
            .filter(Boolean)
            .join(' '),
    ].filter(Boolean);

    return (
        <>
            <Head title={customer.name} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={customer.name}
                        description={`Customer since ${formatDate(customer.createdAt)}`}
                    />
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={communications([slug, customer.id])}>
                                Communication Portal
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={edit([slug, customer.id])}>
                                <Pencil /> Edit
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link
                                href={createWaiver(slug, {
                                    query: { customer: customer.id },
                                })}
                            >
                                <FileSignature /> Issue waiver
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link
                                href={createSubmission(slug, {
                                    query: { customer: customer.id },
                                })}
                            >
                                <Plus /> New submission
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle>Contact</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="space-y-2">
                                <Detail label="Email" value={customer.email} />
                                <Detail label="Phone" value={customer.phone} />
                                <Detail
                                    label="Platform"
                                    value={
                                        customer.platformLabel
                                            ? `${customer.platformLabel}${customer.handle ? ` · ${customer.handle}` : ''}`
                                            : null
                                    }
                                />
                                <Detail
                                    label="Found you via"
                                    value={customer.referralSourceLabel}
                                />
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Shipping address</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {address.length ? (
                                <address className="text-sm not-italic">
                                    {address.map((line) => (
                                        <div key={line}>{line}</div>
                                    ))}
                                </address>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    No address on file.
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Notes</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm whitespace-pre-wrap">
                                {customer.notes || (
                                    <span className="text-muted-foreground">
                                        Nothing yet.
                                    </span>
                                )}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <section className="space-y-3">
                    <Heading variant="small" title="Service waiver" />
                    {customer.hasSignedWaiver ? (
                        <p className="text-sm">
                            Standing authorization is on file
                            {signedWaiver
                                ? ` — signed ${formatDate(signedWaiver.signedAt)} by ${signedWaiver.signerName}`
                                : ''}
                            .
                        </p>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            No signed waiver on file. Work cannot start on their
                            submissions until one is signed.
                        </p>
                    )}
                    {waivers.length === 0 ? (
                        <EmptyState
                            icon={FileSignature}
                            title="No waivers yet"
                            description="Send a signing link. It will cover every batch they send in."
                        />
                    ) : (
                        <div className="rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Signer</TableHead>
                                        <TableHead>Created</TableHead>
                                        <TableHead className="w-24">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {waivers.map((waiver) => (
                                        <ClickableTableRow
                                            key={waiver.id}
                                            href={showWaiver([slug, waiver.id])}
                                        >
                                            <TableCell>
                                                <Link
                                                    href={showWaiver([
                                                        slug,
                                                        waiver.id,
                                                    ])}
                                                    className="inline-flex"
                                                >
                                                    <StatusBadge
                                                        color={
                                                            waiver.statusColor
                                                        }
                                                    >
                                                        {waiver.statusLabel}
                                                    </StatusBadge>
                                                </Link>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {waiver.signerName ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(waiver.createdAt)}
                                            </TableCell>
                                            <TableOpenCell
                                                href={showWaiver([
                                                    slug,
                                                    waiver.id,
                                                ])}
                                            />
                                        </ClickableTableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </section>

                <section className="space-y-3">
                    <Heading variant="small" title="Submissions" />
                    {submissions.total === 0 ? (
                        <EmptyState
                            icon={Package}
                            title="No submissions yet"
                            description="Start one when their cards arrive."
                        />
                    ) : (
                        <div className="rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Submission</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Cards
                                        </TableHead>
                                        <TableHead>Created</TableHead>
                                        <TableHead className="w-24">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {submissions.data.map((submission) => (
                                        <ClickableTableRow
                                            key={submission.id}
                                            href={showSubmission([
                                                slug,
                                                submission.id,
                                            ])}
                                        >
                                            <TableCell>
                                                <Link
                                                    href={showSubmission([
                                                        slug,
                                                        submission.id,
                                                    ])}
                                                    className="font-medium hover:underline"
                                                >
                                                    #{submission.id}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    color={
                                                        submission.statusColor
                                                    }
                                                >
                                                    {submission.statusLabel}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {submission.cardsCount}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    submission.createdAt,
                                                )}
                                            </TableCell>
                                            <TableOpenCell
                                                href={showSubmission([
                                                    slug,
                                                    submission.id,
                                                ])}
                                            />
                                        </ClickableTableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                    <Pagination paginator={submissions} />
                </section>
            </div>
        </>
    );
}

CustomersShow.layout = (props: {
    currentTeam: { slug: string };
    customer: Customer;
}) => ({
    breadcrumbs: [
        { title: 'Customers', href: index(props.currentTeam.slug) },
        {
            title: props.customer.name,
            href: show([props.currentTeam.slug, props.customer.id]),
        },
    ],
});
