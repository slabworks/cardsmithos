import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ImageIcon, Layers, Printer } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { StatusBadge } from '@/components/status-badge';
import TableOpenCell from '@/components/table-open-cell';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { identifiers, index } from '@/routes/cards';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { show as customerShow } from '@/routes/customers';
import { show as submissionShow } from '@/routes/submissions';
import { edit } from '@/routes/submissions/cards';
import type { Option, Paginated, StatusColor } from '@/types';

type CardListItem = {
    id: number;
    name: string;
    tcgLabel: string;
    collector_number: string | null;
    statusLabel: string;
    statusColor: StatusColor;
    imageUrl: string | null;
    customer: { id: number; name: string };
    submissionId: number;
};

type CardFilters = {
    name: string;
    customer: string;
    status: string;
};
type Props = {
    cards: Paginated<CardListItem>;
    filters: CardFilters;
    statuses: Option[];
};

export default function CardsIndex(props: Props) {
    const slug = useCurrentTeamSlug();

    return <CardsTable key={slug} {...props} slug={slug} />;
}

function CardsTable({
    cards,
    filters,
    statuses,
    slug,
}: Props & { slug: string }) {
    const [values, setValues] = useState(filters);
    const { schedule, flush } = useDebouncedVisit();
    const filtering = Object.values(filters).some(Boolean);

    function changeFilter(key: keyof CardFilters, value: string) {
        const next = { ...values, [key]: value };
        setValues(next);
        const url = index.url(slug, {
            query: Object.fromEntries(
                Object.entries(next).filter(([, item]) => item !== ''),
            ),
        });
        if (key === 'status') {
            flush(url);
        } else {
            schedule(url);
        }
    }

    const { csrfToken } = usePage().props;
    const storageKey = `cards:${slug}:selected`;
    const [selectedIds, setSelectedIds] = useState<number[]>(() => {
        try {
            const stored: unknown = JSON.parse(
                sessionStorage.getItem(storageKey) ?? '[]',
            );
            return Array.isArray(stored)
                ? stored.filter(
                      (id): id is number => Number.isSafeInteger(id) && id > 0,
                  )
                : [];
        } catch {
            return [];
        }
    });
    const selected = new Set(selectedIds);
    const pageIds = cards.data.map((card) => card.id);
    const selectedOnPage = pageIds.filter((id) => selected.has(id)).length;

    function updateSelection(ids: number[]) {
        const uniqueIds = [...new Set(ids)];
        setSelectedIds(uniqueIds);
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(uniqueIds));
        } catch {
            // Selection still works on the current page when browser storage is unavailable.
        }
    }

    return (
        <>
            <Head title="Cards" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Cards"
                    description="All cards your store is working on, across customer submissions."
                />
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <FormField id="filter-name" label="Card name">
                        <Input
                            id="filter-name"
                            name="name"
                            placeholder="Search card names"
                            value={values.name}
                            onChange={(event) =>
                                changeFilter('name', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField id="filter-customer" label="Customer">
                        <Input
                            id="filter-customer"
                            name="customer"
                            placeholder="Search customer names"
                            value={values.customer}
                            onChange={(event) =>
                                changeFilter('customer', event.target.value)
                            }
                        />
                    </FormField>
                    <FormField id="filter-status" label="Status">
                        <NativeSelect
                            id="filter-status"
                            name="status"
                            value={values.status}
                            onChange={(event) =>
                                changeFilter('status', event.target.value)
                            }
                        >
                            <option value="">All statuses</option>
                            {statuses.map((status) => (
                                <option key={status.value} value={status.value}>
                                    {status.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <div className="flex items-end">
                        <Button
                            variant="ghost"
                            disabled={!Object.values(values).some(Boolean)}
                            onClick={() => {
                                setValues({
                                    name: '',
                                    customer: '',
                                    status: '',
                                });
                                flush(index.url(slug));
                            }}
                        >
                            Clear filters
                        </Button>
                    </div>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-col gap-1">
                        <p className="text-sm font-medium" aria-live="polite">
                            {selectedIds.length} cards selected
                        </p>
                        <p className="text-muted-foreground text-sm">
                            Selections are kept across pages and filters in this
                            tab.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="ghost"
                            disabled={selectedIds.length === 0}
                            onClick={() => updateSelection([])}
                        >
                            Clear selection
                        </Button>
                        <form
                            action={identifiers.url(slug)}
                            method="post"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <input
                                type="hidden"
                                name="_token"
                                value={csrfToken}
                            />
                            {selectedIds.map((id) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name="card_ids[]"
                                    value={id}
                                />
                            ))}
                            <Button
                                type="submit"
                                disabled={selectedIds.length === 0}
                            >
                                <Printer /> Print card identifiers
                            </Button>
                        </form>
                    </div>
                </div>
                {cards.data.length === 0 ? (
                    <EmptyState
                        icon={Layers}
                        title={filtering ? 'No cards match' : 'No cards yet'}
                        description={
                            filtering
                                ? 'Try different filters or clear them to see all cards.'
                                : 'Cards added to submissions will appear here.'
                        }
                    />
                ) : (
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">
                                        <Checkbox
                                            aria-label="Select all cards on this page"
                                            checked={
                                                selectedOnPage ===
                                                    pageIds.length &&
                                                pageIds.length > 0
                                                    ? true
                                                    : selectedOnPage > 0
                                                      ? 'indeterminate'
                                                      : false
                                            }
                                            onCheckedChange={(checked) =>
                                                updateSelection(
                                                    checked === true
                                                        ? [
                                                              ...selectedIds,
                                                              ...pageIds,
                                                          ]
                                                        : selectedIds.filter(
                                                              (id) =>
                                                                  !pageIds.includes(
                                                                      id,
                                                                  ),
                                                          ),
                                                )
                                            }
                                        />
                                    </TableHead>
                                    <TableHead className="w-20">
                                        Image
                                    </TableHead>
                                    <TableHead>Card</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Customer</TableHead>
                                    <TableHead>Submission</TableHead>
                                    <TableHead className="w-24">
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {cards.data.map((card) => {
                                    const href = edit([
                                        slug,
                                        card.submissionId,
                                        card.id,
                                    ]);

                                    return (
                                        <ClickableTableRow
                                            key={card.id}
                                            href={href}
                                        >
                                            <TableCell>
                                                <Checkbox
                                                    aria-label={`Select ${card.name} from submission #${card.submissionId}`}
                                                    checked={selected.has(
                                                        card.id,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        updateSelection(
                                                            checked === true
                                                                ? [
                                                                      ...selectedIds,
                                                                      card.id,
                                                                  ]
                                                                : selectedIds.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          card.id,
                                                                  ),
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                {card.imageUrl ? (
                                                    <img
                                                        src={card.imageUrl}
                                                        alt={card.name}
                                                        loading="lazy"
                                                        className="h-16 w-12 rounded object-contain"
                                                    />
                                                ) : (
                                                    <div
                                                        className="bg-muted text-muted-foreground flex h-16 w-12 items-center justify-center rounded"
                                                        role="img"
                                                        aria-label="No card image"
                                                    >
                                                        <ImageIcon className="size-5" />
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={href}
                                                    className="font-medium hover:underline"
                                                >
                                                    {card.name}
                                                </Link>
                                                <div className="text-muted-foreground text-sm">
                                                    {card.tcgLabel}
                                                    {card.collector_number
                                                        ? ` · #${card.collector_number}`
                                                        : ''}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge
                                                    color={card.statusColor}
                                                >
                                                    {card.statusLabel}
                                                </StatusBadge>
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={customerShow([
                                                        slug,
                                                        card.customer.id,
                                                    ])}
                                                    className="hover:underline"
                                                >
                                                    {card.customer.name}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <Link
                                                    href={submissionShow([
                                                        slug,
                                                        card.submissionId,
                                                    ])}
                                                    className="hover:underline"
                                                >
                                                    #{card.submissionId}
                                                </Link>
                                            </TableCell>
                                            <TableOpenCell href={href} />
                                        </ClickableTableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                )}
                <Pagination paginator={cards} />
            </div>
        </>
    );
}

CardsIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'Cards', href: index(props.currentTeam.slug) }],
});
