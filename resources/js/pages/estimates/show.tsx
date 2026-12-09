import { Form, Head, Link, useForm, usePage } from '@inertiajs/react';
import { Clipboard, Copy, Link2, Mail, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EstimateCardEditor, {
    type DraftCard,
} from '@/components/estimates/card-editor';
import Heading from '@/components/heading';
import FormField from '@/components/form-field';
import InquiryDetails from '@/components/estimates/inquiry-details';
import { show as inquiryShow } from '@/routes/inquiries';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useClipboard } from '@/hooks/use-clipboard';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import {
    destroy,
    index,
    publish,
    roster,
    send,
    show,
    update,
} from '@/routes/estimates';
import { store as startSubmission } from '@/routes/estimates/submission';
import {
    send as sendWaiverLink,
    store as prepareWaiver,
} from '@/routes/estimates/waiver';
import { edit as editMailingAddress } from '@/routes/shop/mailing-address';
import { show as submissionShow } from '@/routes/submissions';
import {
    index as waiverIndex,
    renew,
    shippingInstructions as emailShippingInstructions,
    show as waiverShow,
} from '@/routes/waivers';
import type { Option } from '@/types';
import type { Estimate, EstimateWaiver } from '@/types/estimate';

type Props = {
    estimate: Estimate;
    waiver: EstimateWaiver | null;
    matchingWaivers?: { id: number; signer_name: string | null }[];
    canPrepareWaiver: boolean;
    estimateCustomers: { id: number; name: string }[];
    submissionId: number | null;
    shippingInstructions: { automatic: boolean; hasMailingAddress: boolean };
    tcgs: Option[];
    catalogGames: string[];
};

export default function EstimatesShow({
    estimate,
    waiver,
    matchingWaivers = [],
    canPrepareWaiver,
    estimateCustomers,
    submissionId,
    shippingInstructions,
    tcgs,
    catalogGames,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { inquiriesEnabled } = usePage().props;
    const canChooseWaiver = !waiver && matchingWaivers.length > 0;
    const [, copy] = useClipboard();
    const draft = estimate.status === 'draft';
    const approved = estimate.items.filter(
        (item) => item.decision === 'approved',
    );
    const responded = estimate.status === 'responded';

    return (
        <>
            <Head title={`Estimate for ${estimate.customerName}`} />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={estimate.customerName}
                            description={
                                estimate.customerEmail ?? 'Share by link'
                            }
                        />
                        <Badge variant="secondary">
                            {estimate.expired
                                ? 'Expired'
                                : estimate.statusLabel}
                        </Badge>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {inquiriesEnabled && estimate.inquiryId ? (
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

                {responded ? (
                    <section
                        aria-label="Submission intake"
                        className="bg-muted/25 space-y-3 rounded-xl border p-5"
                    >
                        <h2 className="text-lg font-semibold">
                            {submissionId
                                ? 'Submission started'
                                : approved.length
                                  ? 'Prepare submission intake'
                                  : 'No repairs approved'}
                        </h2>
                        {approved.length > 0 && !canChooseWaiver && (
                            <IntakeShippingInstructions
                                waiver={waiver}
                                settings={shippingInstructions}
                            />
                        )}
                        {submissionId ? (
                            <Button asChild>
                                <Link
                                    href={submissionShow([slug, submissionId])}
                                >
                                    Open submission #{submissionId}
                                </Link>
                            </Button>
                        ) : approved.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                The customer declined every repair on this
                                estimate.
                            </p>
                        ) : waiver && !waiver.isSigned ? (
                            <div className="space-y-3">
                                {waiver.signingUrl ? (
                                    <>
                                        <p className="text-muted-foreground text-sm">
                                            {estimate.customerEmail
                                                ? `Email the signing link to ${estimate.customerEmail} or copy it to share by DM.`
                                                : 'Copy the signing link to share with the customer.'}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Input
                                                value={waiver.signingUrl}
                                                readOnly
                                                aria-label="Waiver signing link"
                                                className="min-w-40 flex-1"
                                                onFocus={(event) =>
                                                    event.currentTarget.select()
                                                }
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                aria-label="Copy waiver link"
                                                title="Copy waiver link"
                                                onClick={async () => {
                                                    if (!waiver.signingUrl)
                                                        return;
                                                    if (
                                                        await copy(
                                                            waiver.signingUrl,
                                                        )
                                                    ) {
                                                        toast.success(
                                                            'Waiver link copied.',
                                                        );
                                                    } else {
                                                        toast.error(
                                                            'Select the waiver link and copy it manually.',
                                                        );
                                                    }
                                                }}
                                            >
                                                <Clipboard />
                                            </Button>
                                            {estimate.customerEmail && (
                                                <Form
                                                    {...sendWaiverLink.form([
                                                        slug,
                                                        estimate.id,
                                                    ])}
                                                    options={{
                                                        preserveScroll: true,
                                                    }}
                                                >
                                                    {({
                                                        processing,
                                                        errors,
                                                    }) => (
                                                        <>
                                                            <Button
                                                                type="submit"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                <Mail />
                                                                {processing
                                                                    ? 'Sending…'
                                                                    : 'Send Waiver Link'}
                                                            </Button>
                                                            <InputError
                                                                role="alert"
                                                                message={
                                                                    errors.estimate
                                                                }
                                                            />
                                                        </>
                                                    )}
                                                </Form>
                                            )}
                                        </div>
                                    </>
                                ) : waiver.isExpired ? (
                                    <Form
                                        {...renew.form([slug, waiver.id])}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button disabled={processing}>
                                                Renew waiver link
                                            </Button>
                                        )}
                                    </Form>
                                ) : null}
                            </div>
                        ) : canPrepareWaiver && !canChooseWaiver ? (
                            <Form
                                {...prepareWaiver.form([slug, estimate.id])}
                                className="space-y-3"
                                options={{ preserveScroll: true }}
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <p className="text-muted-foreground text-sm">
                                            {estimateCustomers.length === 0
                                                ? `Prepare a waiver for ${estimate.signerName || estimate.customerName} (${estimate.customerEmail}). This adds them to your customers and creates a signing link you can share.`
                                                : `Prepare a signing link to share with ${estimate.customerEmail}.`}
                                        </p>
                                        {estimateCustomers.length > 1 && (
                                            <FormField
                                                id="customer_id"
                                                label="Customer"
                                                error={errors.customer_id}
                                            >
                                                <NativeSelect
                                                    name="customer_id"
                                                    id="customer_id"
                                                    required
                                                    defaultValue=""
                                                >
                                                    <option value="" disabled>
                                                        Choose a matching
                                                        customer
                                                    </option>
                                                    {estimateCustomers.map(
                                                        (customer) => (
                                                            <option
                                                                key={
                                                                    customer.id
                                                                }
                                                                value={
                                                                    customer.id
                                                                }
                                                            >
                                                                {customer.name}{' '}
                                                                · #{customer.id}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </FormField>
                                        )}
                                        {estimateCustomers.length === 1 && (
                                            <input
                                                type="hidden"
                                                name="customer_id"
                                                value={estimateCustomers[0].id}
                                            />
                                        )}
                                        {estimateCustomers.length < 2 && (
                                            <InputError
                                                message={errors.customer_id}
                                            />
                                        )}
                                        <InputError message={errors.estimate} />
                                        <Button disabled={processing}>
                                            Prepare waiver link
                                        </Button>
                                    </>
                                )}
                            </Form>
                        ) : (
                            <>
                                <p className="text-muted-foreground text-sm">
                                    {waiver?.customerId || canChooseWaiver
                                        ? `Start a submission with the ${approved.length} approved card${approved.length === 1 ? '' : 's'} and the quoted repair fees.`
                                        : !inquiriesEnabled && !waiver
                                          ? `Collect a signed waiver for ${estimate.customerEmail} and assign it to the customer. Then refresh this estimate to start intake.`
                                          : 'Confirm the signed waiver and customer to bring the approved cards into a submission.'}
                                </p>
                                {waiver?.customerId || canChooseWaiver ? (
                                    <Form
                                        {...startSubmission.form([
                                            slug,
                                            estimate.id,
                                        ])}
                                    >
                                        {({ processing, errors }) => (
                                            <div className="space-y-2">
                                                {canChooseWaiver && (
                                                    <FormField
                                                        id="service_waiver_id"
                                                        label="Signed waiver"
                                                        error={
                                                            errors.service_waiver_id
                                                        }
                                                    >
                                                        <NativeSelect
                                                            id="service_waiver_id"
                                                            name="service_waiver_id"
                                                            required
                                                            defaultValue={
                                                                matchingWaivers.length ===
                                                                1
                                                                    ? matchingWaivers[0]
                                                                          .id
                                                                    : ''
                                                            }
                                                        >
                                                            {matchingWaivers.length >
                                                                1 && (
                                                                <option value="">
                                                                    Choose a
                                                                    waiver
                                                                </option>
                                                            )}
                                                            {matchingWaivers.map(
                                                                (option) => (
                                                                    <option
                                                                        key={
                                                                            option.id
                                                                        }
                                                                        value={
                                                                            option.id
                                                                        }
                                                                    >
                                                                        #
                                                                        {
                                                                            option.id
                                                                        }{' '}
                                                                        ·{' '}
                                                                        {option.signer_name ??
                                                                            estimate.customerEmail}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </NativeSelect>
                                                    </FormField>
                                                )}
                                                <Button disabled={processing}>
                                                    {processing
                                                        ? 'Starting submission…'
                                                        : 'Start submission'}
                                                </Button>
                                                <InputError
                                                    message={errors.estimate}
                                                />
                                            </div>
                                        )}
                                    </Form>
                                ) : inquiriesEnabled && estimate.inquiryId ? (
                                    <Button asChild>
                                        <Link
                                            href={
                                                inquiryShow.url([
                                                    slug,
                                                    estimate.inquiryId,
                                                ]) + '#intake-waiver'
                                            }
                                        >
                                            Confirm waiver and customer
                                        </Link>
                                    </Button>
                                ) : waiver ? (
                                    <Button asChild>
                                        <Link
                                            href={
                                                waiverShow.url([
                                                    slug,
                                                    waiver.id,
                                                ]) + '#waiver-customer'
                                            }
                                        >
                                            Link waiver to customer
                                        </Link>
                                    </Button>
                                ) : !inquiriesEnabled ? (
                                    <div className="flex flex-wrap gap-2">
                                        <Button asChild>
                                            <a
                                                href={waiverIndex.url(slug)}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                Open waivers in a new tab
                                            </a>
                                        </Button>
                                        <Button asChild variant="outline">
                                            <Link
                                                href={show([slug, estimate.id])}
                                                preserveScroll
                                            >
                                                Refresh estimate
                                            </Link>
                                        </Button>
                                    </div>
                                ) : null}
                            </>
                        )}
                    </section>
                ) : null}
                {inquiriesEnabled &&
                estimate.inquiryId &&
                !waiver &&
                !responded ? (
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

function IntakeShippingInstructions({
    waiver,
    settings,
}: {
    waiver: EstimateWaiver | null;
    settings: Props['shippingInstructions'];
}) {
    const slug = useCurrentTeamSlug();

    if (waiver?.shippingInstructionsSentAt) {
        return (
            <p className="text-muted-foreground text-sm" role="status">
                Shipping instructions emailed{' '}
                {formatDate(waiver.shippingInstructionsSentAt)}.
            </p>
        );
    }

    if (
        !settings.hasMailingAddress &&
        (waiver?.isSigned || settings.automatic)
    ) {
        return (
            <Alert>
                <AlertTitle>Shop mailing address missing</AlertTitle>
                <AlertDescription>
                    <p>
                        <Link
                            href={editMailingAddress(slug)}
                            className="underline underline-offset-4"
                        >
                            Add the shop mailing address
                        </Link>
                        {waiver?.isSigned
                            ? ', then return here to email the signer their shipping instructions.'
                            : ' so shipping instructions can be emailed automatically when the customer signs.'}
                    </p>
                </AlertDescription>
            </Alert>
        );
    }

    if (!waiver?.isSigned) {
        return null;
    }

    return (
        <div className="space-y-2">
            <p className="text-muted-foreground text-sm">
                {waiver.signerEmail
                    ? `Shipping instructions haven’t been emailed to ${waiver.signerEmail}.`
                    : 'Shipping instructions need a signer email address.'}
            </p>
            {waiver.signerEmail && (
                <Form
                    {...emailShippingInstructions.form([slug, waiver.id])}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            size="sm"
                            disabled={processing}
                        >
                            <Mail /> Email shipping instructions
                        </Button>
                    )}
                </Form>
            )}
        </div>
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
            card_title: item.name,
            tcg: item.tcg,
            collector_number: item.collectorNumber ?? '',
            set_name: item.setName ?? '',
            repair_notes: item.repairNotes ?? '',
            fee: (item.feeCents / 100).toFixed(2),
        })),
    });
    const errors: Record<string, string> = form.errors;

    return (
        <div className="space-y-6">
            <p className="text-muted-foreground text-sm">
                Add the cards you’re quoting and set a repair fee for each one.
            </p>
            {(waiver?.cardCount ?? 0) > 0 && (
                <Form
                    {...roster.form([slug, estimate.id])}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            variant="outline"
                            disabled={processing || form.isDirty}
                        >
                            Add {waiver?.cardCount ?? 0} cards from the waiver
                        </Button>
                    )}
                </Form>
            )}
            {form.isDirty && (waiver?.cardCount ?? 0) > 0 ? (
                <p className="text-muted-foreground text-xs">
                    Save your card changes before adding the waiver roster.
                </p>
            ) : null}
            <form
                autoComplete="off"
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
                                    item.id !== null ||
                                    item.card_title.trim() !== '',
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
                    , including {estimate.taxBasisPoints / 100}% tax. Once the
                    customer approves, you can follow up with a service waiver.
                </p>
                <div className="flex flex-wrap gap-3">
                    {estimate.customerEmail && (
                        <Form
                            {...send.form([slug, estimate.id])}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Button
                                        disabled={
                                            processing ||
                                            form.isDirty ||
                                            !estimate.items.length
                                        }
                                    >
                                        <Mail /> Email estimate
                                    </Button>
                                    <InputError
                                        message={
                                            errors.estimate ??
                                            errors.service_waiver_id
                                        }
                                    />
                                </>
                            )}
                        </Form>
                    )}
                    <Form
                        {...publish.form([slug, estimate.id])}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing, errors }) => (
                            <>
                                <Button
                                    variant={
                                        estimate.customerEmail
                                            ? 'outline'
                                            : 'default'
                                    }
                                    disabled={
                                        processing ||
                                        form.isDirty ||
                                        !estimate.items.length
                                    }
                                >
                                    <Link2 /> Create share link
                                </Button>
                                <InputError
                                    message={
                                        errors.estimate ??
                                        errors.service_waiver_id
                                    }
                                />
                            </>
                        )}
                    </Form>
                </div>
                {form.isDirty && (
                    <p className="text-muted-foreground text-xs">
                        Save your changes before sharing.
                    </p>
                )}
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
            <section
                aria-labelledby="customer-estimate-heading"
                className="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 text-sm"
            >
                <div>
                    <h2
                        id="customer-estimate-heading"
                        className="text-base font-semibold"
                    >
                        Customer estimate
                    </h2>
                    <p>
                        Published {formatDate(estimate.publishedAt)}
                        {estimate.expiresAt
                            ? ` · Respond by ${formatDate(estimate.expiresAt)}`
                            : ''}
                    </p>
                    <p className="text-muted-foreground">
                        {estimate.customerEmail}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {estimate.customerUrl && (
                        <Input
                            readOnly
                            value={estimate.customerUrl}
                            aria-label="Customer estimate link"
                            className="w-full sm:w-72"
                            onFocus={(event) => event.target.select()}
                        />
                    )}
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
                                    toast.error(
                                        'Could not copy the estimate link.',
                                    );
                                }
                            }}
                        >
                            <Copy />
                            {copied
                                ? 'Estimate link copied'
                                : 'Copy estimate link'}
                        </Button>
                    ) : null}
                    {estimate.customerEmail &&
                    estimate.status === 'sent' &&
                    !estimate.expired ? (
                        <Form
                            {...send.form([slug, estimate.id])}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing, errors }) => (
                                <div className="space-y-2">
                                    <Button disabled={processing}>
                                        <Mail /> Email estimate
                                    </Button>
                                    <InputError message={errors.estimate} />
                                </div>
                            )}
                        </Form>
                    ) : null}
                </div>
            </section>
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
                                {item.repairNotes && (
                                    <div className="text-sm">
                                        <p className="font-medium">
                                            Repair notes
                                        </p>
                                        <p className="wrap-anywhere whitespace-pre-wrap">
                                            {item.repairNotes}
                                        </p>
                                    </div>
                                )}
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
