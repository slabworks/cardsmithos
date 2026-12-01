import { Form, Head, Link } from '@inertiajs/react';
import {
    Banknote,
    ChevronDown,
    ChevronUp,
    ChevronsUpDown,
    Pencil,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import ClickableTableRow from '@/components/clickable-table-row';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import PaymentsChart from '@/components/payments-chart';
import { StatusBadge } from '@/components/status-badge';
import FormDialog from '@/components/submissions/form-dialog';
import PaymentFormFields from '@/components/submissions/payment-form-fields';
import TableOpenCell from '@/components/table-open-cell';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, store, update } from '@/routes/payments';
import { show as showSubmission } from '@/routes/submissions';
import type { Option, Paginated, StatusColor } from '@/types';

type PaymentRow = {
    id: number;
    amount: string;
    paid_at: string;
    method: string;
    methodLabel: string;
    methodColor: StatusColor;
    reference: string | null;
    note: string | null;
    customerName: string | null;
    submissionId: number | null;
};

type MethodTotal = {
    method: string;
    label: string;
    color: StatusColor;
    total: string;
    count: number;
};

type Filters = {
    currency: string;
    period: string;
    from: string | null;
    to: string | null;
    method: string | null;
    search: string;
    sort: string;
    direction: 'asc' | 'desc';
};

type Series = {
    granularity: 'day' | 'month';
    points: {
        key: string;
        label: string;
        total: string;
        count: number;
        submissionTotal: string;
        submissionCount: number;
        oneOffTotal: string;
        oneOffCount: number;
    }[];
};

type Props = {
    payments: Paginated<PaymentRow>;
    summary: {
        total: string;
        count: number;
        byMethod: MethodTotal[];
    };
    series: Series;
    hasAny: boolean;
    filters: Filters;
    periods: Option[];
    methods: Option[];
    currency: string;
    currencies: string[];
    shopCurrency: string;
};

export default function PaymentsIndex({
    payments,
    summary,
    series,
    hasAny,
    filters,
    periods,
    methods,
    currency,
    currencies,
    shopCurrency,
}: Props) {
    const slug = useCurrentTeamSlug();
    const rangeLabel =
        filters.from && filters.to
            ? `${formatDate(filters.from)} – ${formatDate(filters.to)}`
            : 'All time';
    const methodMax = Math.max(
        ...summary.byMethod.map((bucket) => Number(bucket.total)),
        0,
    );

    return (
        <>
            <Head title="Payments" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-xl">
                        <Heading
                            title="Payments"
                            description="Money collected from customers. If you’re collecting payment for a client submission, add it on that submission’s billing tab so it stays linked to the job."
                        />
                    </div>
                    <FormDialog
                        trigger={
                            <Button>
                                <Plus /> Add one-off payment
                            </Button>
                        }
                        form={store.form(slug)}
                        title="Add one-off payment"
                        description={`Record a payment in the shop currency (${shopCurrency}).`}
                        submitLabel="Record"
                        fields={({ errors }) => (
                            <div className="space-y-4">
                                <PaymentFormFields
                                    errors={errors}
                                    paymentMethods={methods}
                                />
                                <PaymentNoteField errors={errors} />
                            </div>
                        )}
                    />
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <CardPanel className="lg:col-span-2">
                        <CardHeader>
                            <CardDescription>
                                {rangeLabel} · {currency}
                            </CardDescription>
                            <CardTitle className="text-2xl">
                                {formatMoney(summary.total, currency)}
                            </CardTitle>
                            <p className="text-muted-foreground text-sm">
                                {summary.count === 1
                                    ? '1 payment'
                                    : `${summary.count} payments`}
                            </p>
                        </CardHeader>
                        <CardContent>
                            {summary.count === 0 ||
                            series.points.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    No payments in this range.
                                </p>
                            ) : (
                                <PaymentsChart
                                    points={series.points}
                                    currency={currency}
                                    granularity={series.granularity}
                                />
                            )}
                        </CardContent>
                    </CardPanel>

                    <CardPanel>
                        <CardHeader>
                            <CardDescription>By method</CardDescription>
                            <CardTitle className="text-base">
                                How it was paid
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {summary.byMethod.length === 0 ? (
                                <p className="text-muted-foreground text-sm">
                                    No payments in this range.
                                </p>
                            ) : (
                                <div className="flex flex-col gap-4">
                                    {summary.byMethod.map((bucket) => (
                                        <Link
                                            key={bucket.method}
                                            href={index(slug, {
                                                query: paymentQuery(filters, {
                                                    method: bucket.method,
                                                }),
                                            })}
                                            className="group block"
                                            preserveScroll
                                        >
                                            <div className="mb-1.5 flex items-center justify-between gap-3">
                                                <StatusBadge
                                                    color={bucket.color}
                                                >
                                                    {bucket.label}
                                                </StatusBadge>
                                                <span className="text-sm tabular-nums">
                                                    {formatMoney(
                                                        bucket.total,
                                                        currency,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="bg-muted h-2 overflow-hidden rounded-full">
                                                <div
                                                    className="bg-primary h-full rounded-full transition-all group-hover:opacity-80"
                                                    style={{
                                                        width: `${methodMax > 0 ? (Number(bucket.total) / methodMax) * 100 : 0}%`,
                                                    }}
                                                />
                                            </div>
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </CardPanel>
                </div>

                <PaymentFilters
                    key={[
                        filters.period,
                        filters.currency,
                        filters.from,
                        filters.to,
                        filters.method,
                        filters.search,
                    ].join('|')}
                    slug={slug}
                    filters={filters}
                    periods={periods}
                    currencies={currencies}
                    methods={methods}
                />

                {payments.data.length === 0 ? (
                    <EmptyState
                        icon={Banknote}
                        title={
                            hasAny
                                ? 'No payments in this range'
                                : 'No payments yet'
                        }
                        description={
                            hasAny
                                ? 'Try a different date range or method.'
                                : 'Payments recorded on a submission show up here.'
                        }
                        action={
                            hasAny ? (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={index(slug, {
                                            query: { period: 'all', currency },
                                        })}
                                    >
                                        Show all payments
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
                                    <SortableHead
                                        slug={slug}
                                        filters={filters}
                                        column="paid_at"
                                        label="Date"
                                    />
                                    <SortableHead
                                        slug={slug}
                                        filters={filters}
                                        column="customer"
                                        label="Customer"
                                    />
                                    <SortableHead
                                        slug={slug}
                                        filters={filters}
                                        column="method"
                                        label="Method"
                                    />
                                    <SortableHead
                                        slug={slug}
                                        filters={filters}
                                        column="amount"
                                        label="Amount"
                                        align="right"
                                    />
                                    <TableHead className="hidden xl:table-cell">
                                        Submission
                                    </TableHead>
                                    <TableHead className="hidden xl:table-cell">
                                        Reference
                                    </TableHead>
                                    <TableHead className="w-24">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {payments.data.map((payment) => (
                                    <PaymentTableRow
                                        key={payment.id}
                                        payment={payment}
                                        slug={slug}
                                        currency={currency}
                                        methods={methods}
                                    />
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <Pagination paginator={payments} />
            </div>
        </>
    );
}

function PaymentNoteField({
    errors,
    note,
    id = 'payment-note',
}: {
    errors: Record<string, string>;
    note?: string | null;
    id?: string;
}) {
    return (
        <FormField id={id} label="Note" error={errors.note}>
            <Input
                id={id}
                name="note"
                defaultValue={note ?? ''}
                placeholder="What this payment was for"
            />
        </FormField>
    );
}

function PaymentTableRow({
    payment,
    slug,
    currency,
    methods,
}: {
    payment: PaymentRow;
    slug: string;
    currency: string;
    methods: Option[];
}) {
    const label = payment.customerName ?? payment.note ?? 'One-off';
    const cells = (
        <>
            <TableCell className="text-muted-foreground">
                {formatDate(payment.paid_at)}
            </TableCell>
            <TableCell className="font-medium">{label}</TableCell>
            <TableCell>
                <StatusBadge color={payment.methodColor}>
                    {payment.methodLabel}
                </StatusBadge>
            </TableCell>
            <TableCell className="text-right tabular-nums">
                {formatMoney(payment.amount, currency)}
            </TableCell>
            <TableCell className="text-muted-foreground hidden xl:table-cell">
                {payment.submissionId ? `#${payment.submissionId}` : '—'}
            </TableCell>
            <TableCell className="text-muted-foreground hidden xl:table-cell">
                {payment.reference ?? '—'}
            </TableCell>
        </>
    );

    if (payment.submissionId) {
        const href =
            showSubmission.url([slug, payment.submissionId]) + '#billing';

        return (
            <ClickableTableRow href={href}>
                {cells}
                <TableOpenCell href={href} />
            </ClickableTableRow>
        );
    }

    return (
        <TableRow>
            {cells}
            <TableCell className="text-right">
                <div className="flex justify-end gap-1">
                    <FormDialog
                        trigger={
                            <Button
                                variant="ghost"
                                size="icon"
                                aria-label="Edit payment"
                            >
                                <Pencil />
                            </Button>
                        }
                        form={update.form([slug, payment.id])}
                        title="Edit payment"
                        submitLabel="Save"
                        fields={({ errors }) => (
                            <div className="space-y-4">
                                <PaymentFormFields
                                    payment={payment}
                                    errors={errors}
                                    paymentMethods={methods}
                                />
                                <PaymentNoteField
                                    id={`payment-${payment.id}-note`}
                                    errors={errors}
                                    note={payment.note}
                                />
                            </div>
                        )}
                    />
                    <ConfirmDeleteDialog
                        form={destroy.form([slug, payment.id])}
                        title="Delete payment?"
                        description="This one-off payment will be removed."
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Delete payment"
                        >
                            <Trash2 />
                        </Button>
                    </ConfirmDeleteDialog>
                </div>
            </TableCell>
        </TableRow>
    );
}

function PaymentFilters({
    currencies,
    slug,
    filters,
    periods,
    methods,
}: {
    currencies: string[];
    slug: string;
    filters: Filters;
    periods: Option[];
    methods: Option[];
}) {
    const [period, setPeriod] = useState(filters.period);
    const filtering =
        filters.period !== 'last_30_days' ||
        Boolean(filters.method) ||
        filters.search !== '';

    return (
        <Form
            {...index.form.get(slug)}
            className="flex flex-wrap items-center gap-2"
            options={{
                preserveScroll: true,
                preserveState: true,
                replace: true,
            }}
        >
            {currencies.length > 1 && (
                <div className="w-28">
                    <NativeSelect
                        name="currency"
                        defaultValue={filters.currency}
                        aria-label="Report currency"
                    >
                        {currencies.map((code) => (
                            <option key={code} value={code}>
                                {code}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            )}
            <input type="hidden" name="sort" value={filters.sort} />
            <input type="hidden" name="direction" value={filters.direction} />
            <div className="w-40">
                <NativeSelect
                    name="period"
                    value={period}
                    aria-label="Date range"
                    onChange={(event) => setPeriod(event.target.value)}
                >
                    {periods.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <Input
                type="date"
                name={period === 'custom' ? 'from' : undefined}
                defaultValue={filters.from ?? ''}
                aria-label="From"
                className="w-40"
                onChange={() => setPeriod('custom')}
            />
            <Input
                type="date"
                name={period === 'custom' ? 'to' : undefined}
                defaultValue={filters.to ?? ''}
                aria-label="To"
                className="w-40"
                onChange={() => setPeriod('custom')}
            />
            <div className="w-40">
                <NativeSelect
                    name="method"
                    defaultValue={filters.method ?? ''}
                    aria-label="Method"
                >
                    <option value="">All methods</option>
                    {methods.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="relative w-full max-w-xs">
                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                <Input
                    name="search"
                    defaultValue={filters.search}
                    placeholder="Customer, note, reference, or #"
                    className="pl-9"
                    aria-label="Search payments"
                />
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
    );
}

function SortableHead({
    slug,
    filters,
    column,
    label,
    align = 'left',
}: {
    slug: string;
    filters: Filters;
    column: string;
    label: string;
    align?: 'left' | 'right';
}) {
    const active = filters.sort === column;
    const direction = nextDirection(filters, column);

    return (
        <TableHead
            className={align === 'right' ? 'text-right' : undefined}
            aria-sort={
                active
                    ? filters.direction === 'asc'
                        ? 'ascending'
                        : 'descending'
                    : 'none'
            }
        >
            <Link
                href={index(slug, {
                    query: paymentQuery(filters, {
                        sort: column,
                        direction,
                    }),
                })}
                preserveScroll
                className={cn(
                    'hover:text-foreground inline-flex items-center gap-1',
                    align === 'right' && 'ml-auto',
                    active && 'text-foreground',
                )}
            >
                {label}
                {active ? (
                    filters.direction === 'asc' ? (
                        <ChevronUp className="size-3.5" />
                    ) : (
                        <ChevronDown className="size-3.5" />
                    )
                ) : (
                    <ChevronsUpDown className="size-3.5 opacity-40" />
                )}
            </Link>
        </TableHead>
    );
}

function nextDirection(filters: Filters, column: string): 'asc' | 'desc' {
    if (filters.sort !== column) {
        return column === 'customer' || column === 'method' ? 'asc' : 'desc';
    }

    return filters.direction === 'asc' ? 'desc' : 'asc';
}

function paymentQuery(
    filters: Filters,
    overrides: Partial<{
        period: string;
        from: string | null;
        to: string | null;
        method: string | null;
        search: string;
        sort: string;
        direction: 'asc' | 'desc';
    }> = {},
): Record<string, string> {
    const next = { ...filters, ...overrides };
    const query: Record<string, string> = {
        currency: next.currency,
        period: next.period,
        sort: next.sort,
        direction: next.direction,
    };

    if (next.from) {
        query.from = next.from;
    }

    if (next.to) {
        query.to = next.to;
    }

    if (next.method) {
        query.method = next.method;
    }

    if (next.search) {
        query.search = next.search;
    }

    return query;
}

PaymentsIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Payments', href: index(props.currentTeam.slug) }],
});
