import { Head, Link } from '@inertiajs/react';
import { ImageIcon, Layers } from 'lucide-react';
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
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { index } from '@/routes/cards';
import { show as customerShow } from '@/routes/customers';
import { show as submissionShow } from '@/routes/submissions';
import { edit } from '@/routes/submissions/cards';
import type { Paginated, StatusColor } from '@/types';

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

export default function CardsIndex({
    cards,
}: {
    cards: Paginated<CardListItem>;
}) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Cards" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Cards"
                    description="All cards your store is working on, across customer submissions."
                />
                {cards.data.length === 0 ? (
                    <EmptyState
                        icon={Layers}
                        title="No cards yet"
                        description="Cards added to submissions will appear here."
                    />
                ) : (
                    <div className="rounded-xl border">
                        <Table>
                            <TableHeader>
                                <TableRow>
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
