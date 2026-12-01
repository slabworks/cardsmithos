import { Head } from '@inertiajs/react';
import { Layers, MessageCircle, Truck } from 'lucide-react';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import CardPhotoMarkOverlay from '@/components/submissions/card-photo-mark-overlay';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { CustomerPhoto, StatusColor } from '@/types';

type PortalCard = {
    id: number;
    name: string;
    tcgLabel: string;
    collector_number: string | null;
    conditionBeforeLabel: string | null;
    conditionAfterLabel: string | null;
    customerUpdate: {
        status: string;
        statusLabel: string;
        statusColor: StatusColor;
        steps: string[];
        discussion: string | null;
        photos: CustomerPhoto[];
    };
};

type Props = {
    shop: { name: string; contactEmail: string | null };
    customer: { name: string };
    submission: {
        id: number;
        status: string;
        statusLabel: string;
        statusColor: StatusColor;
        createdAt: string | null;
    };
    returns: {
        id: number;
        shippedOn: string;
        carrier: string | null;
        trackingNumber: string | null;
    }[];
    cards: PortalCard[];
};

const photoGroups = [
    { kind: 'pending', label: 'Pending' },
    { kind: 'in_progress', label: 'In progress' },
    { kind: 'completed', label: 'Completed' },
    { kind: 'issue', label: 'Issues' },
] as const;

export default function PortalShow({
    shop,
    customer,
    submission,
    returns,
    cards,
}: Props) {
    return (
        <>
            <Head title={`Your cards — ${shop.name}`} />

            <div className="flex flex-col gap-8">
                <div className="space-y-3">
                    <p className="text-muted-foreground text-sm">
                        {shop.name} · Submission #{submission.id}
                    </p>
                    <Heading
                        title={`Hi ${firstName(customer.name)}`}
                        description={`Progress on the cards you sent in${submission.createdAt ? ` on ${formatDate(submission.createdAt)}` : ''}.`}
                    />
                    <StatusBadge color={submission.statusColor}>
                        {submission.statusLabel}
                    </StatusBadge>
                </div>

                {returns.length > 0 && (
                    <section
                        aria-label="Return shipping"
                        className="bg-card space-y-3 rounded-xl border p-5"
                    >
                        <h2 className="flex items-center gap-2 font-semibold">
                            <Truck className="size-5" /> Return shipping
                        </h2>
                        <ul className="divide-y">
                            {returns.map((shipment) => (
                                <li
                                    key={shipment.id}
                                    className="space-y-1 py-2 text-sm"
                                >
                                    <p>
                                        Shipped {formatDate(shipment.shippedOn)}
                                        {shipment.carrier
                                            ? ` with ${shipment.carrier}`
                                            : ''}
                                    </p>
                                    {shipment.trackingNumber && (
                                        <p className="text-muted-foreground break-all">
                                            Tracking{' '}
                                            <span className="text-foreground font-mono select-all">
                                                {shipment.trackingNumber}
                                            </span>
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {cards.length === 0 ? (
                    <EmptyState
                        icon={Layers}
                        title="No cards yet"
                        description={`${shop.name} hasn't added cards to this submission.`}
                    />
                ) : (
                    <div className="grid gap-6">
                        {cards.map((card) => (
                            <PortalCardPanel key={card.id} card={card} />
                        ))}
                    </div>
                )}

                {shop.contactEmail ? (
                    <p className="text-muted-foreground text-sm">
                        Questions? Email{' '}
                        <a
                            href={`mailto:${shop.contactEmail}`}
                            className="underline underline-offset-4"
                        >
                            {shop.contactEmail}
                        </a>
                        .
                    </p>
                ) : null}
            </div>
        </>
    );
}

function PortalCardPanel({ card }: { card: PortalCard }) {
    const update = card.customerUpdate;
    const groupedPhotos = photoGroups
        .map((group) => ({
            ...group,
            photos: update.photos.filter((photo) => photo.kind === group.kind),
        }))
        .filter((group) => group.photos.length > 0);

    return (
        <CardPanel>
            <CardHeader className="gap-3">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <CardTitle>{card.name}</CardTitle>
                        <CardDescription>
                            {card.tcgLabel}
                            {card.collector_number
                                ? ` · ${card.collector_number}`
                                : ''}
                        </CardDescription>
                    </div>
                    <StatusBadge color={update.statusColor}>
                        {update.statusLabel}
                    </StatusBadge>
                </div>
                {card.conditionBeforeLabel || card.conditionAfterLabel ? (
                    <p className="text-muted-foreground text-sm">
                        Condition: {card.conditionBeforeLabel ?? '—'}
                        {card.conditionAfterLabel
                            ? ` → ${card.conditionAfterLabel}`
                            : ''}
                    </p>
                ) : null}
            </CardHeader>
            <CardContent className="space-y-6">
                {update.discussion ? (
                    <Alert>
                        <MessageCircle />
                        <AlertTitle>Things to discuss</AlertTitle>
                        <AlertDescription className="whitespace-pre-wrap">
                            {update.discussion}
                        </AlertDescription>
                    </Alert>
                ) : null}

                {update.steps.length > 0 ? (
                    <div className="space-y-2">
                        <h3 className="text-sm font-medium">Steps taken</h3>
                        <ol className="list-decimal space-y-1 pl-5 text-sm">
                            {update.steps.map((step, index) => (
                                <li key={`${index}-${step}`}>{step}</li>
                            ))}
                        </ol>
                    </div>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        No steps have been posted for this card yet.
                    </p>
                )}

                {groupedPhotos.length > 0 ? (
                    <div className="space-y-4">
                        {groupedPhotos.map((group) => (
                            <div key={group.kind} className="space-y-2">
                                <h3 className="text-sm font-medium">
                                    {group.label} photos
                                </h3>
                                <div className="flex flex-wrap items-start gap-4">
                                    {group.photos.map((photo) =>
                                        (photo.marks?.length ?? 0) > 0 ? (
                                            <PortalMarkedPhoto
                                                key={photo.id}
                                                photo={photo}
                                            />
                                        ) : (
                                            <a
                                                key={photo.id}
                                                href={photo.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="size-24 overflow-hidden rounded-md border"
                                            >
                                                <img
                                                    src={
                                                        photo.thumbUrl ??
                                                        photo.url
                                                    }
                                                    alt={photo.name}
                                                    className="size-full object-cover"
                                                />
                                            </a>
                                        ),
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                ) : null}
            </CardContent>
        </CardPanel>
    );
}

function PortalMarkedPhoto({ photo }: { photo: CustomerPhoto }) {
    const marks = photo.marks ?? [];

    return (
        <figure className="w-full space-y-2">
            <div className="relative overflow-hidden rounded-md border">
                <img
                    src={photo.url}
                    alt={photo.name}
                    className="block w-full"
                />
                <CardPhotoMarkOverlay marks={marks} />
            </div>
            <figcaption>
                <ul className="space-y-1 text-sm">
                    {marks.map((mark) => (
                        <li key={mark.id}>
                            <span
                                className={cn(
                                    mark.completed &&
                                        'text-muted-foreground line-through',
                                )}
                            >
                                {mark.label}
                            </span>
                            {mark.completed ? (
                                <span className="text-muted-foreground">
                                    {' '}
                                    · done
                                </span>
                            ) : null}
                        </li>
                    ))}
                </ul>
            </figcaption>
        </figure>
    );
}

function firstName(name: string): string {
    return name.trim().split(/\s+/)[0] || name;
}
