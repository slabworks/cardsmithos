import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { reminderLabel } from '@/components/submissions/card-treatments';
import { Images, Layers, Pencil, Plus, Printer, Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import CardFormFields from '@/components/submissions/card-form-fields';
import FormDialog from '@/components/submissions/form-dialog';
import {
    openIssueCount,
    photoCount,
} from '@/components/submissions/photo-counts';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDuration, formatMoney } from '@/lib/format';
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
    | 'customerCardStatuses'
    | 'customerPhotoKinds'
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
    const [now, setNow] = useState<number | null>(null);
    useEffect(() => {
        const tick = () => setNow(Date.now());
        tick();
        const timer = window.setInterval(tick, 30000);
        return () => window.clearInterval(timer);
    }, []);
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const currency = shop.currency;

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading
                    variant="small"
                    title="Cards"
                    description="Track the work on each card. Open Photos to mark issues on an image, or edit a card to update its details."
                />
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
                    action={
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
                    }
                />
            ) : (
                <div className="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Card</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Treatment</TableHead>
                                <TableHead>Condition</TableHead>
                                <TableHead>Time</TableHead>
                                <TableHead className="text-right">
                                    Fee
                                </TableHead>
                                <TableHead>Photos</TableHead>
                                <TableHead className="w-24" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {cards.map((card) => (
                                <TableRow
                                    key={card.id}
                                    id={`card-${card.id}`}
                                    className="scroll-mt-24"
                                >
                                    <TableCell className="whitespace-normal">
                                        <div className="flex items-center gap-3">
                                            {card.imageUrl ? (
                                                <Dialog>
                                                    <DialogTrigger asChild>
                                                        <button
                                                            type="button"
                                                            aria-label={`View ${card.name}`}
                                                            className="focus-visible:ring-ring shrink-0 cursor-pointer rounded focus-visible:ring-2 focus-visible:outline-hidden"
                                                        >
                                                            <img
                                                                src={
                                                                    card.imageUrl
                                                                }
                                                                alt=""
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
                                                {card.customerUpdate
                                                    .discussion ? (
                                                    <div className="text-xs text-amber-700 dark:text-amber-300">
                                                        Portal: things to
                                                        discuss
                                                    </div>
                                                ) : null}
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <StatusBadge color={card.statusColor}>
                                            {card.statusLabel}
                                        </StatusBadge>
                                    </TableCell>
                                    <TableCell>
                                        <Link
                                            href={`${editCard.url([slug, submission.id, card.id])}#treatments`}
                                            className="text-sm hover:underline"
                                        >
                                            {card.treatments.find(
                                                (treatment) =>
                                                    !treatment.endedAt,
                                            )?.stageLabel ??
                                                'No active treatment'}
                                        </Link>
                                        {card.treatments
                                            .filter(
                                                (treatment) =>
                                                    !treatment.endedAt,
                                            )
                                            .map((treatment) => (
                                                <p
                                                    key={treatment.id}
                                                    className="text-muted-foreground max-w-48 text-xs whitespace-normal"
                                                >
                                                    {reminderLabel(
                                                        treatment,
                                                        now,
                                                    )}
                                                </p>
                                            ))}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground text-xs">
                                        {card.conditionBeforeLabel ?? '—'} →{' '}
                                        {card.conditionAfterLabel ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {formatDuration(card.restoration_time)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {formatMoney(
                                            card.estimated_fee,
                                            currency,
                                        )}
                                        <div className="text-muted-foreground text-xs">
                                            {card.fee_is_manual
                                                ? 'manual'
                                                : card.rateTypeLabel.toLowerCase()}
                                        </div>
                                        {card.declared_value ? (
                                            <div className="text-muted-foreground text-xs">
                                                worth{' '}
                                                {formatMoney(
                                                    card.declared_value,
                                                    currency,
                                                )}
                                            </div>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={`${editCard.url([slug, submission.id, card.id])}#photos`}
                                            >
                                                <Images />
                                                Photos
                                                {photoCount(card) > 0
                                                    ? ` (${photoCount(card)})`
                                                    : ''}
                                                {openIssueCount(card) > 0
                                                    ? ` · ${openIssueCount(card)} open`
                                                    : ''}
                                            </Link>
                                        </Button>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Edit ${card.name}`}
                                                asChild
                                            >
                                                <Link
                                                    href={editCard([
                                                        slug,
                                                        submission.id,
                                                        card.id,
                                                    ])}
                                                >
                                                    <Pencil />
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
                                                    aria-label="Remove card"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </ConfirmDeleteDialog>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </section>
    );
}
