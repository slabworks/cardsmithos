import { Form, Head, Link, useForm } from '@inertiajs/react';
import { Copy, Mail, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EstimateCardEditor, {
    type DraftCard,
} from '@/components/estimates/card-editor';
import Heading from '@/components/heading';
import InquiryDetails from '@/components/estimates/inquiry-details';
import { show as inquiryShow } from '@/routes/inquiries';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { destroy, index, roster, send, show, update } from '@/routes/estimates';
import { show as waiverShow } from '@/routes/waivers';
import type { Option } from '@/types';
import type { Estimate, EstimateWaiver } from '@/types/estimate';

type Props = {
    estimate: Estimate;
    waiver: EstimateWaiver | null;
    tcgs: Option[];
    catalogGames: string[];
};

export default function EstimatesShow({
    estimate,
    waiver,
    tcgs,
    catalogGames,
}: Props) {
    const slug = useCurrentTeamSlug();
    const draft = estimate.status === 'draft';

    return (
        <>
            <Head title={`Estimate for ${estimate.customerName}`} />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={estimate.customerName}
                            description={`Sends to ${estimate.customerEmail}`}
                        />
                        <Badge variant="secondary">
                            {estimate.expired
                                ? 'Expired'
                                : estimate.statusLabel}
                        </Badge>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {estimate.inquiryId ? (
                            <Button variant="outline" asChild>
                                <Link
                                    href={inquiryShow([
                                        slug,
                                        estimate.inquiryId,
                                    ])}
                                >
                                    Source inquiry
                                </Link>
                            </Button>
                        ) : null}
                        {waiver ? (
                            <Button variant="outline" asChild>
                                <Link href={waiverShow([slug, waiver.id])}>
                                    Waiver #{waiver.id}
                                </Link>
                            </Button>
                        ) : null}

                        {draft ? (
                            <ConfirmDeleteDialog
                                form={destroy.form([slug, estimate.id])}
                                title="Delete this draft?"
                                description="The estimate and its cards will be removed."
                            >
                                <Button variant="destructive">
                                    <Trash2 /> Delete
                                </Button>
                            </ConfirmDeleteDialog>
                        ) : null}
                    </div>
                </div>

                {!waiver ? (
                    <p className="bg-muted rounded-lg p-4 text-sm">
                        This estimate started from an inquiry. You can send it
                        for approval now. Link a signed waiver from the inquiry
                        before repair work begins.
                    </p>
                ) : null}
                {draft ? (
                    <DraftEditor
                        key={estimate.items.map((item) => item.id).join(',')}
                        estimate={estimate}
                        waiver={waiver}
                        tcgs={tcgs}
                        catalogGames={catalogGames}
                    />
                ) : (
                    <SentEstimate estimate={estimate} />
                )}
            </div>
        </>
    );
}

function DraftEditor({
    estimate,
    waiver,
    tcgs,
    catalogGames,
}: {
    estimate: Estimate;
    waiver: EstimateWaiver | null;
    tcgs: Option[];
    catalogGames: string[];
}) {
    const slug = useCurrentTeamSlug();
    const form = useForm({
        items: estimate.items.map((item): DraftCard => ({
            key: `item-${item.id}`,
            id: item.id,
            catalog_card_id: item.catalogCardId,
            image_url: item.imageUrl,
            name: item.name,
            tcg: item.tcg,
            collector_number: item.collectorNumber ?? '',
            set_name: item.setName ?? '',
            fee: (item.feeCents / 100).toFixed(2),
        })),
    });
    const errors: Record<string, string> = form.errors;

    return (
        <div className="space-y-6">
            <p className="text-muted-foreground text-sm">
                Review the cards and customer reported damage, then set a fee
                for each card.
            </p>
            <div className="flex flex-wrap gap-2">
                {(waiver?.cardCount ?? 0) > 0 ? (
                    <Form
                        {...roster.form([slug, estimate.id])}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                variant="outline"
                                disabled={processing || form.isDirty}
                            >
                                Add {waiver?.cardCount ?? 0} cards from the
                                waiver
                            </Button>
                        )}
                    </Form>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        No waiver cards are available to add.
                    </p>
                )}
            </div>
            {form.isDirty && (waiver?.cardCount ?? 0) > 0 ? (
                <p className="text-muted-foreground text-xs">
                    Save your card changes before adding the waiver roster.
                </p>
            ) : null}
            <form
                className="space-y-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.patch(update.url([slug, estimate.id]), {
                        preserveScroll: true,
                    });
                }}
            >
                <InputError message={errors.estimate ?? errors.items} />
                <EstimateCardEditor
                    cards={form.data.items}
                    tcgs={tcgs}
                    catalogGames={catalogGames}
                    inquiryDetails={Object.fromEntries(
                        estimate.items.map((item) => [
                            item.id,
                            item.inquiryDetails,
                        ]),
                    )}
                    currency={estimate.currency}
                    errors={errors}
                    disabled={form.processing}
                    onChange={(items) => form.setData('items', items)}
                    onRemove={(key) => {
                        const removed = form.data.items.find(
                            (item) => item.key === key,
                        );
                        const items = form.data.items.filter(
                            (item) => item.key !== key,
                        );

                        if (!removed?.id) {
                            form.setData('items', items);

                            return;
                        }

                        form.setData(
                            'items',
                            items.filter(
                                (item) =>
                                    item.id !== null || item.name.trim() !== '',
                            ),
                        );
                        form.patch(update.url([slug, estimate.id]), {
                            preserveScroll: true,
                        });
                    }}
                />
                <div className="flex flex-wrap items-center gap-3">
                    <Button disabled={form.processing}>Save estimate</Button>
                    {form.recentlySuccessful ? (
                        <span
                            role="status"
                            className="text-muted-foreground text-sm"
                        >
                            Saved.
                        </span>
                    ) : null}
                </div>
            </form>
            <div className="bg-muted/20 space-y-3 rounded-xl border p-5">
                <p className="text-sm">
                    Quoted total:{' '}
                    <strong>
                        {formatMoney(
                            estimate.totals.total / 100,
                            estimate.currency,
                        )}
                    </strong>
                    , including {estimate.taxBasisPoints / 100}% tax. Tax and
                    the recipient email are confirmed when you send. Approval
                    does not replace the signed repair waiver.
                </p>
                <Form
                    {...send.form([slug, estimate.id])}
                    options={{ preserveScroll: true }}
                >
                    {({ processing, errors: sendErrors }) => (
                        <div className="space-y-2">
                            <Button
                                disabled={
                                    processing ||
                                    form.isDirty ||
                                    form.data.items.length === 0
                                }
                            >
                                <Mail /> Send to {estimate.customerEmail}
                            </Button>
                            <InputError message={sendErrors.estimate} />
                            {form.isDirty ? (
                                <p className="text-muted-foreground text-xs">
                                    Save before sending.
                                </p>
                            ) : null}
                        </div>
                    )}
                </Form>
            </div>
        </div>
    );
}

function SentEstimate({ estimate }: { estimate: Estimate }) {
    const slug = useCurrentTeamSlug();
    const [copied, setCopied] = useState(false);
    const responded = estimate.status === 'responded';
    const total = responded
        ? (estimate.approvedTotals.total ?? 0)
        : estimate.totals.total;

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm">
                <div>
                    <p>
                        Sent {formatDate(estimate.publishedAt)}
                        {estimate.expiresAt
                            ? ` · Respond by ${formatDate(estimate.expiresAt)}`
                            : ''}
                    </p>
                    <p className="text-muted-foreground">
                        {estimate.customerEmail}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {estimate.customerUrl ? (
                        <Button
                            variant="outline"
                            onClick={async () => {
                                try {
                                    await navigator.clipboard.writeText(
                                        estimate.customerUrl!,
                                    );
                                    setCopied(true);
                                    toast.success('Estimate link copied');
                                } catch {
                                    toast.error('Could not copy the link');
                                }
                            }}
                        >
                            <Copy /> {copied ? 'Copied' : 'Copy customer link'}
                        </Button>
                    ) : null}
                    {estimate.status === 'sent' && !estimate.expired ? (
                        <Form
                            {...send.form([slug, estimate.id])}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing, errors }) => (
                                <div className="space-y-2">
                                    <Button disabled={processing}>
                                        <Mail /> Resend email
                                    </Button>
                                    <InputError message={errors.estimate} />
                                </div>
                            )}
                        </Form>
                    ) : null}
                </div>
            </div>
            <div className="divide-y rounded-xl border">
                {estimate.items.map((item) => (
                    <article
                        key={item.id}
                        className="flex flex-wrap justify-between gap-4 p-5"
                    >
                        <div className="flex min-w-0 flex-1 gap-4">
                            {item.imageUrl ? (
                                <img
                                    src={item.imageUrl}
                                    alt=""
                                    className="h-24 w-16 shrink-0 rounded object-contain"
                                />
                            ) : null}
                            <div className="min-w-0 flex-1 space-y-2">
                                <h2 className="font-semibold">{item.name}</h2>
                                <InquiryDetails details={item.inquiryDetails} />
                                <p className="text-muted-foreground text-xs">
                                    {[
                                        item.tcgLabel,
                                        item.setName,
                                        item.collectorNumber,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            </div>
                        </div>
                        <div className="space-y-2 text-right">
                            <p className="font-semibold">
                                {formatMoney(
                                    item.feeCents / 100,
                                    estimate.currency,
                                )}
                            </p>
                            <Badge
                                variant={
                                    item.decision === 'approved'
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {item.decision ?? 'Awaiting response'}
                            </Badge>
                        </div>
                    </article>
                ))}
            </div>
            <div className="bg-muted/20 rounded-xl border p-5 text-sm">
                <p>
                    {responded ? 'Approved' : 'Quoted'} total:{' '}
                    <strong>
                        {formatMoney(total / 100, estimate.currency)}
                    </strong>
                </p>
                {responded ? (
                    <p className="mt-2">
                        Confirmed by {estimate.signerName} on{' '}
                        {formatDate(estimate.respondedAt)}.
                    </p>
                ) : null}
                {estimate.customerNote ? (
                    <p className="mt-2 whitespace-pre-wrap">
                        Customer note: {estimate.customerNote}
                    </p>
                ) : null}
            </div>
        </div>
    );
}

EstimatesShow.layout = (props: Props & { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Estimates', href: index(props.currentTeam.slug) },
        {
            title: props.estimate.customerName,
            href: show([props.currentTeam.slug, props.estimate.id]),
        },
    ],
});
