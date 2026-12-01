import { Link } from '@inertiajs/react';
import { ArrowRight, Layers, Plus, Printer, Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import CardFormFields from '@/components/submissions/card-form-fields';
import FormDialog from '@/components/submissions/form-dialog';
import QuickCardPhotos from '@/components/submissions/quick-card-photos';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatMoney } from '@/lib/format';
import { identifiers } from '@/routes/submissions';
import {
    destroy as destroyCard,
    store as storeCard,
    edit as editCard,
} from '@/routes/submissions/cards';
import type { SubmissionWorkspaceProps } from '@/types';

type Props = Pick<
    SubmissionWorkspaceProps,
    | 'submission'
    | 'cards'
    | 'shop'
    | 'tcgs'
    | 'catalogGames'
    | 'cardStatuses'
    | 'cardConditions'
    | 'rateTypes'
>;

export default function SubmissionCards({
    submission,
    cards,
    shop,
    tcgs,
    catalogGames,
    cardStatuses,
    cardConditions,
    rateTypes,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const currency = shop.currency;
    const nextCard =
        cards.find((card) => card.status === 'in_progress') ??
        cards.find((card) => card.status === 'pending');
    const canContinueRepair =
        waiverSigned && ['pending', 'in_progress'].includes(submission.status);

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading variant="small" title="Cards and repairs" />
                <div className="flex flex-wrap items-center gap-2">
                    {cards.length > 0 ? (
                        <Button variant="outline" size="sm" asChild>
                            <a
                                href={identifiers.url(ids)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer />
                                Print card identifiers
                            </a>
                        </Button>
                    ) : null}
                    <FormDialog
                        trigger={
                            <Button size="sm">
                                <Plus /> Add card
                            </Button>
                        }
                        form={storeCard.form(ids)}
                        title="Add card"
                        submitLabel="Add card"
                        className="max-h-[90vh] overflow-y-auto sm:max-w-3xl"
                        fields={({ errors }) => (
                            <CardFormFields
                                errors={errors}
                                tcgs={tcgs}
                                catalogGames={catalogGames}
                                cardStatuses={cardStatuses}
                                cardConditions={cardConditions}
                                rateTypes={rateTypes}
                                waiverSigned={waiverSigned}
                                shop={shop}
                            />
                        )}
                    />
                </div>
            </div>

            {cards.length === 0 ? (
                <EmptyState
                    icon={Layers}
                    title="No cards yet"
                    description="Add each card the customer sent in."
                />
            ) : (
                <div className="space-y-4">
                    {nextCard && canContinueRepair && (
                        <div className="bg-muted/50 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3">
                            <div>
                                <p className="text-muted-foreground text-xs">
                                    {nextCard.status === 'in_progress'
                                        ? 'Repair in progress'
                                        : 'Next card'}
                                </p>
                                <p className="font-medium">{nextCard.name}</p>
                            </div>
                            <Button size="sm" asChild>
                                <Link
                                    href={
                                        editCard.url([
                                            slug,
                                            submission.id,
                                            nextCard.id,
                                        ]) + '#repair-steps'
                                    }
                                >
                                    {nextCard.status === 'in_progress'
                                        ? 'Resume repair'
                                        : 'Open repair steps'}{' '}
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </div>
                    )}
                    <ul className="bg-card divide-y rounded-xl border">
                        {cards.map((card) => (
                            <li
                                key={card.id}
                                id={`card-${card.id}`}
                                className="grid scroll-mt-20 gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_auto] lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:items-center"
                            >
                                <div className="flex min-w-0 items-center gap-3">
                                    {card.imageUrl ? (
                                        <Dialog>
                                            <DialogTrigger asChild>
                                                <button
                                                    type="button"
                                                    aria-label={`View ${card.name}`}
                                                    className="focus-visible:ring-ring shrink-0 cursor-pointer rounded focus-visible:ring-2 focus-visible:outline-hidden"
                                                >
                                                    <img
                                                        src={card.imageUrl}
                                                        alt=""
                                                        loading="lazy"
                                                        className="h-12 w-9 rounded object-cover"
                                                    />
                                                </button>
                                            </DialogTrigger>
                                            <DialogContent className="sm:max-w-md">
                                                <DialogHeader>
                                                    <DialogTitle>
                                                        {card.name}
                                                    </DialogTitle>
                                                    <DialogDescription>
                                                        {card.tcgLabel}
                                                    </DialogDescription>
                                                </DialogHeader>
                                                <img
                                                    src={card.imageUrl}
                                                    alt={card.name}
                                                    className="mx-auto max-h-[70vh] w-auto rounded object-contain"
                                                />
                                            </DialogContent>
                                        </Dialog>
                                    ) : null}
                                    <div className="min-w-0">
                                        <Link
                                            href={editCard([
                                                slug,
                                                submission.id,
                                                card.id,
                                            ])}
                                            className="font-medium hover:underline"
                                        >
                                            {card.name}
                                        </Link>
                                        <div className="text-muted-foreground text-xs">
                                            {card.tcgLabel}
                                            {card.collector_number
                                                ? ` · ${card.collector_number}`
                                                : ''}
                                            {card.work_done
                                                ? ` · ${card.work_done}`
                                                : ''}
                                        </div>
                                        {card.customerUpdate.discussion ? (
                                            <div className="text-xs text-amber-700 dark:text-amber-300">
                                                Customer discussion requested
                                            </div>
                                        ) : null}
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <StatusBadge color={card.statusColor}>
                                        {card.statusLabel}
                                    </StatusBadge>
                                    <div className="text-sm">
                                        {formatMoney(
                                            card.estimated_fee,
                                            currency,
                                        )}
                                        <span className="text-muted-foreground ml-1 text-xs">
                                            {card.fee_is_manual
                                                ? 'manual'
                                                : card.rateTypeLabel.toLowerCase()}
                                        </span>
                                        {card.declared_value && (
                                            <p className="text-muted-foreground text-xs">
                                                Declared{' '}
                                                {formatMoney(
                                                    card.declared_value,
                                                    currency,
                                                )}
                                            </p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-1">
                                    <QuickCardPhotos
                                        slug={slug}
                                        submissionId={submission.id}
                                        card={card}
                                    />
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={editCard([
                                                slug,
                                                submission.id,
                                                card.id,
                                            ])}
                                            aria-label={`Open ${card.name}`}
                                        >
                                            Open card <ArrowRight />
                                        </Link>
                                    </Button>
                                    <ConfirmDeleteDialog
                                        form={destroyCard.form([
                                            slug,
                                            submission.id,
                                            card.id,
                                        ])}
                                        title={`Remove ${card.name}?`}
                                        description="Its photos will be deleted too."
                                        confirmLabel="Remove"
                                    >
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove ${card.name}`}
                                        >
                                            <Trash2 />
                                        </Button>
                                    </ConfirmDeleteDialog>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
