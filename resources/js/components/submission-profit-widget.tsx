import { Link } from '@inertiajs/react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { show } from '@/routes/submissions';

export type SubmissionProfit = {
    month: string;
    count: number;
    average: string | null;
    total: string;
    expenses: string;
    submissions: {
        id: number;
        customerName: string;
        revenue: string;
        expenses: string;
        profit: string;
    }[];
};

export default function SubmissionProfitWidget({
    summary,
    currency,
    slug,
}: {
    summary: SubmissionProfit;
    currency: string;
    slug: string;
}) {
    return (
        <Card>
            <CardHeader className="flex flex-wrap items-start justify-between gap-4">
                <div className="space-y-1">
                    <CardTitle>Estimated profit per submission</CardTitle>
                    <CardDescription>
                        {summary.month} · Submissions with payments this month
                    </CardDescription>
                </div>
                <div className="text-left sm:text-right">
                    <p className="text-muted-foreground text-xs">
                        Average per submission
                    </p>
                    <p className="text-2xl font-semibold tracking-tight">
                        {summary.average === null
                            ? '—'
                            : formatMoney(summary.average, currency)}
                    </p>
                </div>
            </CardHeader>
            <CardContent className="space-y-4">
                {summary.count === 0 ? (
                    <p className="text-muted-foreground text-sm">
                        No submission payments this month. Record a payment
                        against a submission to see its estimated profit.
                    </p>
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <div>
                                <p className="text-muted-foreground text-xs">
                                    Submissions paid
                                </p>
                                <p className="font-medium">{summary.count}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">
                                    Shop expenses allocated
                                </p>
                                <p className="font-medium">
                                    {formatMoney(summary.expenses, currency)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground text-xs">
                                    Estimated total profit
                                </p>
                                <p className="font-medium">
                                    {formatMoney(summary.total, currency)}
                                </p>
                            </div>
                        </div>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Submission</TableHead>
                                    <TableHead className="text-right">
                                        Collected, less shipping
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Expense share
                                    </TableHead>
                                    <TableHead className="text-right">
                                        Est. profit
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {summary.submissions.map((submission) => (
                                    <TableRow key={submission.id}>
                                        <TableCell>
                                            <Link
                                                href={show([
                                                    slug,
                                                    submission.id,
                                                ])}
                                                className="font-medium hover:underline"
                                            >
                                                #{submission.id} ·{' '}
                                                {submission.customerName}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {formatMoney(
                                                submission.revenue,
                                                currency,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {formatMoney(
                                                submission.expenses,
                                                currency,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">
                                            {formatMoney(
                                                submission.profit,
                                                currency,
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        {summary.count > summary.submissions.length && (
                            <p className="text-muted-foreground text-xs">
                                Showing the 8 newest submissions with payments.
                                The average includes all {summary.count}.
                            </p>
                        )}
                    </>
                )}
                <p className="text-muted-foreground text-xs">
                    Payments collected this month minus their shipping share and
                    an equal share of this month’s shop expenses. Shipping
                    expenses are excluded to avoid counting shipping twice. Tax
                    is included, matching dashboard revenue. One-off payments
                    and unrecorded labor or materials are excluded.
                </p>
            </CardContent>
        </Card>
    );
}
