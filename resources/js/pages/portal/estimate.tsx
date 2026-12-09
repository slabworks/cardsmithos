import InquiryDetails from '@/components/estimates/inquiry-details';
import { Form, Head, useForm } from '@inertiajs/react';
import { ArrowRight, Check, CheckCircle2 } from 'lucide-react';
import { useRef } from 'react';
import FormField from '@/components/form-field';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatDate, formatMoney } from '@/lib/format';
import type { Estimate } from '@/types/estimate';

type Props = {
    shop: { name: string; contactEmail: string | null };
    estimate: Estimate;
    canRespond: boolean;
    respondUrl: string;
    waiverSigningUrl: string | null;
    waiverLinkExpired: boolean;
    requestWaiverUrl: string | null;
};

export default function CustomerEstimate(props: Props) {
    return (
        <EstimateReview
            key={`${props.estimate.id}-${props.estimate.status}`}
            {...props}
        />
    );
}

function EstimateReview({
    shop,
    estimate,
    canRespond,
    respondUrl,
    waiverSigningUrl,
    waiverLinkExpired,
    requestWaiverUrl,
}: Props) {
    const emailInput = useRef<HTMLInputElement>(null);
    const form = useForm({
        signer_name: '',
        customer_email: estimate.customerEmail ?? '',
        accepted: false,
        customer_note: '',
        decisions: estimate.items.map((item) => ({
            id: item.id,
            decision: item.decision ?? '',
        })),
    });
    const errors: Record<string, string> = form.errors;
    const responded = estimate.status === 'responded';
    const pending = form.data.decisions.filter((item) => !item.decision).length;
    const approved = estimate.items.filter(
        (item) =>
            form.data.decisions.find((row) => row.id === item.id)?.decision ===
            'approved',
    );
    const subtotal = responded
        ? (estimate.approvedTotals.subtotal ?? 0)
        : approved.reduce((sum, item) => sum + item.feeCents, 0);
    const tax = responded
        ? (estimate.approvedTotals.tax ?? 0)
        : Math.floor((subtotal * estimate.taxBasisPoints + 5000) / 10000);
    const total = responded
        ? (estimate.approvedTotals.total ?? 0)
        : subtotal + tax;
    const money = (cents: number) =>
        formatMoney(cents / 100, estimate.currency);
    const decide = (id: number, decision: string) =>
        form.setData(
            'decisions',
            form.data.decisions.map((item) =>
                item.id === id ? { ...item, decision } : item,
            ),
        );

    return (
        <>
            <Head title={`Repair estimate — ${shop.name}`} />
            <div className="space-y-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <p className="text-muted-foreground text-sm font-medium">
                            {shop.name}
                        </p>
                        <h1 className="text-3xl font-semibold tracking-tight">
                            {responded
                                ? 'Your decisions are saved'
                                : 'Approve the cards in this quote'}
                        </h1>
                        <p className="text-muted-foreground max-w-2xl">
                            {responded
                                ? `Hi ${estimate.customerName}. Keep this link for a copy of your quote and decisions.`
                                : `Hi ${estimate.customerName}. Review the fee for each card. You can approve some cards and decline others.`}
                        </p>
                    </div>
                    <Badge variant={responded ? 'default' : 'secondary'}>
                        {estimate.expired ? 'Expired' : estimate.statusLabel}
                    </Badge>
                </header>
                {!canRespond && !responded ? (
                    <div
                        role="status"
                        className="bg-muted/40 rounded-xl border p-5"
                    >
                        <p className="font-medium">
                            {estimate.expired
                                ? 'This estimate has expired.'
                                : 'This estimate is no longer available for approval.'}
                        </p>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Contact the shop if you still want a quote.
                        </p>
                    </div>
                ) : null}
                {responded ? (
                    <div
                        role="status"
                        className="flex gap-3 rounded-xl border border-emerald-600/30 bg-emerald-500/5 p-5"
                    >
                        <CheckCircle2 className="size-6 shrink-0 text-emerald-600" />
                        <div>
                            <h2 className="font-semibold">
                                {approved.length
                                    ? `${approved.length} card${approved.length === 1 ? '' : 's'} approved · ${money(total)}`
                                    : 'All cards declined'}
                            </h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                Confirmed by {estimate.signerName} on{' '}
                                {formatDate(estimate.respondedAt)}. No payment
                                has been taken.
                            </p>
                            {waiverSigningUrl ? (
                                <Button asChild className="mt-4">
                                    <a href={waiverSigningUrl}>
                                        Continue to service waiver{' '}
                                        <ArrowRight />
                                    </a>
                                </Button>
                            ) : requestWaiverUrl ? (
                                <Form
                                    method="post"
                                    action={requestWaiverUrl}
                                    className="mt-4"
                                >
                                    {({ processing }) => (
                                        <Button disabled={processing}>
                                            Continue to service waiver{' '}
                                            <ArrowRight />
                                        </Button>
                                    )}
                                </Form>
                            ) : waiverLinkExpired ? (
                                <p className="mt-2 text-sm">
                                    Your waiver link has expired. Ask the shop
                                    to renew it, then return here to sign.
                                </p>
                            ) : approved.length > 0 ? (
                                <p className="mt-2 text-sm">
                                    The shop will follow up about your approved
                                    cards. Wait for mailing instructions before
                                    sending them.
                                </p>
                            ) : null}
                        </div>
                    </div>
                ) : null}
                {canRespond ? (
                    <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                        <p className="text-muted-foreground">
                            {estimate.items.length - pending} of{' '}
                            {estimate.items.length} cards reviewed ·{' '}
                            {estimate.currency} · Respond by{' '}
                            {formatDate(estimate.expiresAt)}
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={form.processing}
                            onClick={() =>
                                form.setData(
                                    'decisions',
                                    form.data.decisions.map((item) => ({
                                        ...item,
                                        decision: 'approved',
                                    })),
                                )
                            }
                        >
                            <Check /> Approve all cards
                        </Button>
                    </div>
                ) : null}
                <section
                    aria-label="Itemized estimate"
                    className="overflow-hidden rounded-xl border"
                >
                    <div className="bg-muted/40 flex justify-between border-b px-5 py-3 text-xs font-medium tracking-wide uppercase">
                        <span>Card</span>
                        <span>Fee</span>
                    </div>
                    <div className="divide-y">
                        {estimate.items.map((item, index) => {
                            const decision = form.data.decisions.find(
                                (row) => row.id === item.id,
                            )?.decision;

                            return (
                                <article
                                    key={item.id}
                                    className="grid gap-4 p-5 sm:grid-cols-[1fr_11rem]"
                                >
                                    <div className="flex gap-4">
                                        {item.imageUrl ? (
                                            <img
                                                src={item.imageUrl}
                                                alt=""
                                                className="h-24 w-16 shrink-0 rounded object-contain"
                                            />
                                        ) : null}
                                        <div className="min-w-0 space-y-2">
                                            <h2 className="font-semibold">
                                                {item.name}{' '}
                                                <span className="text-muted-foreground text-xs font-normal">
                                                    {[
                                                        item.tcgLabel,
                                                        item.setName,
                                                        item.collectorNumber,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </span>
                                            </h2>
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
                                            <InquiryDetails
                                                details={item.inquiryDetails}
                                            />
                                        </div>
                                    </div>
                                    <div className="flex flex-col items-start gap-3 sm:items-end">
                                        <p className="text-lg font-semibold">
                                            {money(item.feeCents)}
                                        </p>
                                        {canRespond ? (
                                            <div
                                                className="flex gap-2"
                                                role="group"
                                                aria-label={`Decision for ${item.name}`}
                                            >
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        decision === 'approved'
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    aria-pressed={
                                                        decision === 'approved'
                                                    }
                                                    disabled={form.processing}
                                                    onClick={() =>
                                                        decide(
                                                            item.id,
                                                            'approved',
                                                        )
                                                    }
                                                >
                                                    {decision === 'approved' ? (
                                                        <Check />
                                                    ) : null}
                                                    Approve
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        decision === 'declined'
                                                            ? 'secondary'
                                                            : 'ghost'
                                                    }
                                                    aria-pressed={
                                                        decision === 'declined'
                                                    }
                                                    disabled={form.processing}
                                                    onClick={() =>
                                                        decide(
                                                            item.id,
                                                            'declined',
                                                        )
                                                    }
                                                >
                                                    Decline
                                                </Button>
                                            </div>
                                        ) : (
                                            <Badge variant="outline">
                                                {item.decision ?? 'Not decided'}
                                            </Badge>
                                        )}
                                        <InputError
                                            message={
                                                errors[
                                                    `decisions.${index}.decision`
                                                ]
                                            }
                                        />
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                </section>
                <div className="grid items-start gap-6 md:grid-cols-[1fr_20rem]">
                    <div className="space-y-4 rounded-xl border p-5">
                        <h2 className="text-lg font-semibold">
                            {responded
                                ? 'Your confirmation'
                                : 'Confirm your decisions'}
                        </h2>
                        {canRespond ? (
                            <form
                                id="estimate-response"
                                className="space-y-4"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    form.post(respondUrl, {
                                        preserveScroll: true,
                                        onError: (errors) => {
                                            if (errors.customer_email) {
                                                emailInput.current?.focus();
                                            }
                                        },
                                    });
                                }}
                            >
                                <InputError
                                    message={
                                        errors.estimate ?? errors.decisions
                                    }
                                />
                                <FormField
                                    id="signer-name"
                                    label="Your full name"
                                    error={errors.signer_name}
                                >
                                    <Input
                                        id="signer-name"
                                        autoComplete="name"
                                        value={form.data.signer_name}
                                        onChange={(event) =>
                                            form.setData(
                                                'signer_name',
                                                event.target.value,
                                            )
                                        }
                                        required
                                        maxLength={255}
                                    />
                                </FormField>
                                <FormField
                                    id="customer-email"
                                    label={
                                        estimate.customerEmail
                                            ? 'Your email address'
                                            : 'Your email address (required)'
                                    }
                                >
                                    <Input
                                        ref={emailInput}
                                        id="customer-email"
                                        name="customer_email"
                                        type="email"
                                        autoComplete="email"
                                        required={!estimate.customerEmail}
                                        readOnly={Boolean(
                                            estimate.customerEmail,
                                        )}
                                        maxLength={255}
                                        aria-invalid={Boolean(
                                            errors.customer_email,
                                        )}
                                        aria-describedby={
                                            errors.customer_email
                                                ? 'customer-email-error'
                                                : undefined
                                        }
                                        value={form.data.customer_email}
                                        onChange={(event) =>
                                            form.setData(
                                                'customer_email',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        id="customer-email-error"
                                        role="alert"
                                        message={errors.customer_email}
                                    />
                                </FormField>
                                <FormField
                                    id="customer-note"
                                    label="Note to the shop (optional)"
                                    error={errors.customer_note}
                                >
                                    <Textarea
                                        id="customer-note"
                                        value={form.data.customer_note}
                                        onChange={(event) =>
                                            form.setData(
                                                'customer_note',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={5000}
                                    />
                                </FormField>
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="accepted"
                                        checked={form.data.accepted}
                                        onCheckedChange={(value) =>
                                            form.setData(
                                                'accepted',
                                                value === true,
                                            )
                                        }
                                    />
                                    <Label
                                        htmlFor="accepted"
                                        className="text-sm leading-relaxed font-normal"
                                    >
                                        {estimate.terms}
                                    </Label>
                                </div>
                                <InputError message={errors.accepted} />
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        pending > 0 ||
                                        !form.data.accepted ||
                                        !form.data.signer_name.trim()
                                    }
                                >
                                    Confirm{' '}
                                    {approved.length
                                        ? `and approve ${money(total)}`
                                        : 'declined repairs'}{' '}
                                    <ArrowRight />
                                </Button>
                                {pending > 0 ? (
                                    <p
                                        className="text-muted-foreground text-xs"
                                        role="status"
                                    >
                                        Approve or decline the remaining{' '}
                                        {pending} card
                                        {pending === 1 ? '' : 's'} to continue.
                                    </p>
                                ) : null}
                            </form>
                        ) : (
                            <>
                                <p className="text-muted-foreground text-sm">
                                    {estimate.terms}
                                </p>
                                {estimate.customerNote ? (
                                    <p className="text-sm whitespace-pre-wrap">
                                        Your note: {estimate.customerNote}
                                    </p>
                                ) : null}
                            </>
                        )}
                    </div>
                    <aside className="bg-muted/20 space-y-4 rounded-xl border p-5">
                        <h2 className="font-semibold">Approved work only</h2>
                        <dl className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <dt>Repairs ({approved.length} cards)</dt>
                                <dd>{money(subtotal)}</dd>
                            </div>
                            <div className="flex justify-between">
                                <dt>Tax ({estimate.taxBasisPoints / 100}%)</dt>
                                <dd>{money(tax)}</dd>
                            </div>
                            <div className="flex justify-between border-t pt-3 text-lg font-semibold">
                                <dt>Total</dt>
                                <dd>{money(total)}</dd>
                            </div>
                        </dl>
                        <p className="text-muted-foreground text-xs leading-relaxed">
                            No payment is taken when you approve. Return
                            shipping is quoted separately.
                        </p>
                    </aside>
                </div>
                {shop.contactEmail ? (
                    <a
                        href={`mailto:${shop.contactEmail}`}
                        className="text-sm underline"
                    >
                        Questions? Contact the shop
                    </a>
                ) : null}
            </div>
        </>
    );
}
