import { Head, Link } from '@inertiajs/react';
import { Plus, Search, Users } from 'lucide-react';
import { useState } from 'react';
import ClickableTableRow from '@/components/clickable-table-row';
import PrintCustomerNames from '@/components/print-customer-names';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import TableOpenCell from '@/components/table-open-cell';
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
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { formatDate } from '@/lib/format';
import { create, index, show } from '@/routes/customers';
import type { CustomerListItem, Paginated } from '@/types';

type Props = {
    customers: Paginated<CustomerListItem>;
    filters: { search: string };
    printCustomers?: Pick<CustomerListItem, 'id' | 'name'>[];
};

export default function CustomersIndex({
    customers,
    filters,
    printCustomers,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { schedule } = useDebouncedVisit();
    const [search, setSearch] = useState(filters.search);

    return (
        <>
            <Head title="Customers" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Customers"
                        description="Everyone who has sent you cards."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New customer
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex w-full max-w-md items-center gap-2">
                        <div className="relative flex-1">
                            <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                            <Input
                                name="search"
                                value={search}
                                placeholder="Search name, email, handle"
                                className="pl-9"
                                onChange={(event) => {
                                    const next = event.target.value;
                                    setSearch(next);
                                    schedule(
                                        index.url(slug, {
                                            query: next ? { search: next } : {},
                                        }),
                                    );
                                }}
                            />
                        </div>
                        {search ? (
                            <Button variant="ghost" asChild>
                                <Link href={index(slug)}>Clear</Link>
                            </Button>
                        ) : null}
                    </div>

                    <PrintCustomerNames
                        customers={printCustomers}
                        disabled={!filters.search && customers.total === 0}
                    />
                </div>

                {customers.data.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title={
                            filters.search
                                ? 'No customers match'
                                : 'No customers yet'
                        }
                        description={
                            filters.search
                                ? 'Try a different search.'
                                : 'Add your first customer to start a submission.'
                        }
                        action={
                            !filters.search ? (
                                <Button asChild>
                                    <Link href={create(slug)}>
                                        <Plus /> New customer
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
                                    <TableHead>Name</TableHead>
                                    <TableHead>Contact</TableHead>
                                    <TableHead>Platform</TableHead>
                                    <TableHead className="text-right">
                                        Submissions
                                    </TableHead>
                                    <TableHead>Added</TableHead>
                                    <TableHead className="w-24">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {customers.data.map((customer) => (
                                    <ClickableTableRow
                                        key={customer.id}
                                        href={show([slug, customer.id])}
                                    >
                                        <TableCell>
                                            <Link
                                                href={show([slug, customer.id])}
                                                className="font-medium hover:underline"
                                            >
                                                {customer.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {customer.email ??
                                                customer.phone ??
                                                '—'}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {customer.platformLabel
                                                ? `${customer.platformLabel}${customer.handle ? ` · ${customer.handle}` : ''}`
                                                : '—'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {customer.submissionsCount}
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {formatDate(customer.createdAt)}
                                        </TableCell>
                                        <TableOpenCell
                                            href={show([slug, customer.id])}
                                        />
                                    </ClickableTableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                <Pagination paginator={customers} />
            </div>
        </>
    );
}

CustomersIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Customers', href: index(props.currentTeam.slug) }],
});
