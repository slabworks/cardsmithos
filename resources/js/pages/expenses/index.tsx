import { Form, Head, Link } from '@inertiajs/react';
import { Pencil, Plus, Receipt, Trash2 } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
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
import { create, destroy, edit, index } from '@/routes/expenses';
import type { Expense, Option, Paginated, StatusColor } from '@/types';

type Props = {
    expenses: Paginated<Expense>;
    summary: {
        total: string;
        byCategory: {
            category: string;
            label: string;
            color: StatusColor;
            total: string;
        }[];
    };
    filters: { category: string | null; month: string | null };
    categories: Option[];
    currency: string;
};

export default function ExpensesIndex({
    expenses,
    summary,
    filters,
    categories,
    currency,
}: Props) {
    const slug = useCurrentTeamSlug();
    const filtering = Boolean(filters.category || filters.month);

    return (
        <>
            <Head title="Expenses" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Expenses"
                        description="Supplies, shipping, tools — everything the shop spends."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> Record expense
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <CardPanel>
                        <CardHeader>
                            <CardDescription>
                                Total{filters.month ? ' this month' : ''}
                            </CardDescription>
                            <CardTitle className="text-2xl">
                                {formatMoney(summary.total, currency)}
                            </CardTitle>
                        </CardHeader>
                    </CardPanel>
                    {summary.byCategory.slice(0, 3).map((bucket) => (
                        <CardPanel key={bucket.category}>
                            <CardHeader>
                                <CardDescription>
                                    {bucket.label}
                                </CardDescription>
                                <CardTitle className="text-2xl">
                                    {formatMoney(bucket.total, currency)}
                                </CardTitle>
                            </CardHeader>
                        </CardPanel>
                    ))}
                </div>

                <Form
                    {...index.form.get(slug)}
                    className="flex flex-wrap items-center gap-2"
                    options={{ preserveState: true, replace: true }}
                >
                    <Input
                        type="month"
                        name="month"
                        defaultValue={filters.month ?? ''}
                        className="w-44"
                        aria-label="Month"
                    />
                    <div className="w-44">
                        <NativeSelect
                            name="category"
                            defaultValue={filters.category ?? ''}
                            aria-label="Category"
                        >
                            <option value="">All categories</option>
                            {categories.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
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

                {expenses.data.length === 0 ? (
                    <EmptyState
                        icon={Receipt}
                        title={
                            filtering ? 'No expenses match' : 'No expenses yet'
                        }
                        description={
                            filtering
                                ? 'Try a different month or category.'
                                : 'Record what you spend to see real margins.'
                        }
                    />
                ) : (
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Date</TableHead>
                                    <TableHead>Description</TableHead>
                                    <TableHead>Category</TableHead>
                                    <TableHead className="text-right">
                                        Amount
                                    </TableHead>
                                    <TableHead className="w-24" />
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {expenses.data.map((expense) => (
                                    <ClickableTableRow
                                        key={expense.id}
                                        href={edit([slug, expense.id])}
                                    >
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(expense.occurred_at)}
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            <div className="font-medium">
                                                {expense.description}
                                            </div>
                                            {expense.notes ? (
                                                <div className="text-muted-foreground text-xs">
                                                    {expense.notes}
                                                </div>
                                            ) : null}
                                        </TableCell>
                                        <TableCell>
                                            <StatusBadge
                                                color={expense.categoryColor}
                                            >
                                                {expense.categoryLabel}
                                            </StatusBadge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {formatMoney(
                                                expense.amount,
                                                currency,
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <Link
                                                        href={edit([
                                                            slug,
                                                            expense.id,
                                                        ])}
                                                        aria-label="Edit expense"
                                                    >
                                                        <Pencil />
                                                    </Link>
                                                </Button>
                                                <ConfirmDeleteDialog
                                                    form={destroy.form([
                                                        slug,
                                                        expense.id,
                                                    ])}
                                                    title="Delete expense?"
                                                    description={`"${expense.description}" will be removed.`}
                                                >
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Delete expense"
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </ConfirmDeleteDialog>
                                            </div>
                                        </TableCell>
                                    </ClickableTableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <Pagination paginator={expenses} />
            </div>
        </>
    );
}

ExpensesIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Expenses', href: index(props.currentTeam.slug) }],
});
