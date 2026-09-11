import { Form, Head, Link } from '@inertiajs/react';
import {
    Check,
    Copy,
    CreditCard,
    FileText,
    Layers,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import CardFormFields from '@/components/submissions/card-form-fields';
import CardPhotos from '@/components/submissions/card-photos';
import FormDialog from '@/components/submissions/form-dialog';
import PaymentFormFields from '@/components/submissions/payment-form-fields';
import ShipmentFormFields from '@/components/submissions/shipment-form-fields';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatDuration, formatMoney } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { destroy, index, show, update } from '@/routes/submissions';
import {
    destroy as destroyCard,
    store as storeCard,
    update as updateCard,
} from '@/routes/submissions/cards';
import { create as createInvoice } from '@/routes/submissions/invoice';
import {
    destroy as destroyPayment,
    store as storePayment,
    update as updatePayment,
} from '@/routes/submissions/payments';
import {
    destroy as destroyShipment,
    store as storeShipment,
    update as updateShipment,
} from '@/routes/submissions/shipments';
import { renew as renewWaiver } from '@/routes/submissions/waiver';
import type {
    Card,
    CustomerOption,
    CustomerSummary,
    Payment,
    Shipment,
    SubmissionSummary,
    SubmissionTotals,
    Waiver,
    WorkflowOptions,
} from '@/types';

type Props = WorkflowOptions & {
    submission: SubmissionSummary;
    customer: CustomerSummary;
    waiver: Waiver | null;
    cards: Card[];
    payments: Payment[];
    shipments: Shipment[];
    totals: SubmissionTotals;
    shop: {
        currency: string;
        hourlyRate: string | null;
        defaultFixedRate: string | null;
    };
    customers: CustomerOption[];
};

function CopyButton({ value }: { value: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={async () => {
                await navigator.clipboard.writeText(value);
                setCopied(true);
                setTimeout(() => setCopied(false), 1500);
            }}
        >
            {copied ? <Check /> : <Copy />}
            {copied ? 'Copied' : 'Copy link'}
        </Button>
    );
}

export default function SubmissionsShow(props: Props) {
    const {
        submission,
        customer,
        waiver,
        cards,
        payments,
        shipments,
        totals,
        shop,
        customers,
        submissionStatuses,
        cardStatuses,
        cardConditions,
        tcgs,
        rateTypes,
        paymentMethods,
        shipmentDirections,
    } = props;
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const currency = shop.currency;

    return (
        <>
            <Head title={`Submission #${submission.id}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={`Submission #${submission.id}`}
                            description={`Created ${formatDate(submission.createdAt)}`}
                        />
                        <div className="flex items-center gap-2">
                            <StatusBadge color={submission.statusColor}>
                                {submission.statusLabel}
                            </StatusBadge>
                            <Link
                                href={showCustomer([slug, customer.id])}
                                className="text-sm hover:underline"
                            >
                                {customer.name}
                            </Link>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link href={createInvoice(ids)}>
                                <FileText /> Invoice
                            </Link>
                        </Button>
                        <ConfirmDeleteDialog
                            form={destroy.form(ids)}
                            title="Delete this submission?"
                            description="Cards, photos, payments, and shipments in it will be deleted."
                        >
                            <Button variant="destructive">
                                <Trash2 /> Delete
                            </Button>
                        </ConfirmDeleteDialog>
                    </div>
                </div>

                {!waiverSigned ? (
                    <Alert>
                        <AlertTitle>Waiting on the service waiver</AlertTitle>
                        <AlertDescription>
                            Send the customer the signing link below. Cards stay
                            pending and the submission cannot move to "In
                            progress" until it is signed.
                        </AlertDescription>
                    </Alert>
                ) : null}

                <div className="grid gap-6 lg:grid-cols-3">
                    <CardPanel className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle>Details</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...update.form(ids)}
                                className="grid gap-4 sm:grid-cols-2"
                                options={{ preserveScroll: true }}
                            >
                                {({
                                    errors,
                                    processing,
                                    recentlySuccessful,
                                }) => (
                                    <>
                                        <FormField
                                            id="status"
                                            label="Status"
                                            error={errors.status}
                                        >
                                            <NativeSelect
                                                id="status"
                                                name="status"
                                                defaultValue={submission.status}
                                            >
                                                {submissionStatuses.map(
                                                    (option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                            disabled={
                                                                !waiverSigned &&
                                                                [
                                                                    'in_progress',
                                                                    'complete',
                                                                ].includes(
                                                                    option.value,
                                                                )
                                                            }
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField
                                            id="customer_id"
                                            label="Customer"
                                            error={errors.customer_id}
                                        >
                                            <NativeSelect
                                                id="customer_id"
                                                name="customer_id"
                                                defaultValue={String(
                                                    customer.id,
                                                )}
                                            >
                                                {customers.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                        <FormField
                                            id="notes"
                                            label="Notes"
                                            error={errors.notes}
                                            className="sm:col-span-2"
                                        >
                                            <Textarea
                                                id="notes"
                                                name="notes"
                                                rows={3}
                                                defaultValue={
                                                    submission.notes ?? ''
                                                }
                                            />
                                        </FormField>
                                        <div className="flex items-center gap-3 sm:col-span-2">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Save
                                            </Button>
                                            {recentlySuccessful ? (
                                                <span className="text-muted-foreground text-sm">
                                                    Saved.
                                                </span>
                                            ) : null}
                                        </div>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </CardPanel>

                    <div className="flex flex-col gap-6">
                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Service waiver</CardTitle>
                                <CardDescription>
                                    {waiver?.isSigned
                                        ? `Signed ${formatDate(waiver.signedAt)} by ${waiver.signerName}`
                                        : waiver?.isExpired
                                          ? `Link expired ${formatDate(waiver.expiresAt)}`
                                          : waiver
                                            ? `Link valid until ${formatDate(waiver.expiresAt)}`
                                            : 'No waiver issued.'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {waiver?.isSigned ? (
                                    <Badge variant="secondary">
                                        <Check /> Signed
                                    </Badge>
                                ) : null}
                                {waiver?.signingUrl ? (
                                    <div className="space-y-2">
                                        <p className="bg-muted truncate rounded-md px-2 py-1 font-mono text-xs">
                                            {waiver.signingUrl}
                                        </p>
                                        <div className="flex gap-2">
                                            <CopyButton
                                                value={waiver.signingUrl}
                                            />
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                asChild
                                            >
                                                <a
                                                    href={waiver.signingUrl}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    Preview
                                                </a>
                                            </Button>
                                        </div>
                                    </div>
                                ) : null}
                                {!waiver?.isSigned ? (
                                    <Form
                                        {...renewWaiver.form(ids)}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                <RefreshCw />
                                                {waiver
                                                    ? 'Issue a new link'
                                                    : 'Issue waiver'}
                                            </Button>
                                        )}
                                    </Form>
                                ) : null}
                            </CardContent>
                        </CardPanel>

                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Balance</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Card fees
                                        </dt>
                                        <dd>
                                            {formatMoney(totals.fees, currency)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Shipping
                                        </dt>
                                        <dd>
                                            {formatMoney(
                                                totals.shipping,
                                                currency,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Paid
                                        </dt>
                                        <dd>
                                            −
                                            {formatMoney(totals.paid, currency)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between border-t pt-1 font-medium">
                                        <dt>Balance due</dt>
                                        <dd>
                                            {formatMoney(
                                                totals.balance,
                                                currency,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </CardPanel>
                    </div>
                </div>

                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <Heading
                            variant="small"
                            title="Cards"
                            description={`${cards.length} in this submission`}
                        />
                        <FormDialog
                            trigger={
                                <Button size="sm">
                                    <Plus /> Add card
                                </Button>
                            }
                            form={storeCard.form(ids)}
                            title="Add card"
                            submitLabel="Add card"
                            className="sm:max-w-2xl"
                            fields={({ errors }) => (
                                <CardFormFields
                                    errors={errors}
                                    tcgs={tcgs}
                                    cardStatuses={cardStatuses}
                                    cardConditions={cardConditions}
                                    rateTypes={rateTypes}
                                    waiverSigned={waiverSigned}
                                    shop={shop}
                                />
                            )}
                        />
                    </div>

                    {cards.length === 0 ? (
                        <EmptyState
                            icon={Layers}
                            title="No cards yet"
                            description="Add each card the customer sent in."
                        />
                    ) : (
                        <div className="rounded-xl border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Card</TableHead>
                                        <TableHead>Status</TableHead>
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
                                        <TableRow key={card.id}>
                                            <TableCell className="whitespace-normal">
                                                <div className="font-medium">
                                                    {card.name}
                                                </div>
                                                <div className="text-muted-foreground text-xs">
                                                    {card.tcgLabel}
                                                    {card.work_done
                                                        ? ` · ${card.work_done}`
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
                                            <TableCell className="text-muted-foreground text-xs">
                                                {card.conditionBeforeLabel ??
                                                    '—'}{' '}
                                                →{' '}
                                                {card.conditionAfterLabel ??
                                                    '—'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDuration(
                                                    card.restoration_time,
                                                )}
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
                                            </TableCell>
                                            <TableCell>
                                                <CardPhotos
                                                    slug={slug}
                                                    submissionId={submission.id}
                                                    card={card}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex justify-end gap-1">
                                                    <FormDialog
                                                        trigger={
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label="Edit card"
                                                            >
                                                                <Pencil />
                                                            </Button>
                                                        }
                                                        form={updateCard.form([
                                                            slug,
                                                            submission.id,
                                                            card.id,
                                                        ])}
                                                        title="Edit card"
                                                        submitLabel="Save"
                                                        className="sm:max-w-2xl"
                                                        fields={({
                                                            errors,
                                                        }) => (
                                                            <CardFormFields
                                                                card={card}
                                                                errors={errors}
                                                                tcgs={tcgs}
                                                                cardStatuses={
                                                                    cardStatuses
                                                                }
                                                                cardConditions={
                                                                    cardConditions
                                                                }
                                                                rateTypes={
                                                                    rateTypes
                                                                }
                                                                waiverSigned={
                                                                    waiverSigned
                                                                }
                                                                shop={shop}
                                                            />
                                                        )}
                                                    />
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

                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="space-y-3">
                        <div className="flex items-center justify-between">
                            <Heading variant="small" title="Payments" />
                            <FormDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        <Plus /> Record payment
                                    </Button>
                                }
                                form={storePayment.form(ids)}
                                title="Record payment"
                                submitLabel="Record"
                                fields={({ errors }) => (
                                    <PaymentFormFields
                                        errors={errors}
                                        paymentMethods={paymentMethods}
                                        suggestedAmount={
                                            Number(totals.balance) > 0
                                                ? totals.balance
                                                : undefined
                                        }
                                    />
                                )}
                            />
                        </div>
                        {payments.length === 0 ? (
                            <EmptyState
                                icon={CreditCard}
                                title="No payments yet"
                            />
                        ) : (
                            <div className="rounded-xl border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Date</TableHead>
                                            <TableHead>Method</TableHead>
                                            <TableHead className="text-right">
                                                Amount
                                            </TableHead>
                                            <TableHead className="w-20" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {payments.map((payment) => (
                                            <TableRow key={payment.id}>
                                                <TableCell>
                                                    {formatDate(
                                                        payment.paid_at,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {payment.methodLabel}
                                                    {payment.reference ? (
                                                        <span className="text-muted-foreground text-xs">
                                                            {' '}
                                                            ·{' '}
                                                            {payment.reference}
                                                        </span>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {formatMoney(
                                                        payment.amount,
                                                        currency,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <FormDialog
                                                            trigger={
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label="Edit payment"
                                                                >
                                                                    <Pencil />
                                                                </Button>
                                                            }
                                                            form={updatePayment.form(
                                                                [
                                                                    slug,
                                                                    submission.id,
                                                                    payment.id,
                                                                ],
                                                            )}
                                                            title="Edit payment"
                                                            submitLabel="Save"
                                                            fields={({
                                                                errors,
                                                            }) => (
                                                                <PaymentFormFields
                                                                    payment={
                                                                        payment
                                                                    }
                                                                    errors={
                                                                        errors
                                                                    }
                                                                    paymentMethods={
                                                                        paymentMethods
                                                                    }
                                                                />
                                                            )}
                                                        />
                                                        <ConfirmDeleteDialog
                                                            form={destroyPayment.form(
                                                                [
                                                                    slug,
                                                                    submission.id,
                                                                    payment.id,
                                                                ],
                                                            )}
                                                            title="Delete payment?"
                                                            description="The balance will be recalculated."
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label="Delete payment"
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

                    <section className="space-y-3">
                        <div className="flex items-center justify-between">
                            <Heading variant="small" title="Shipments" />
                            <FormDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        <Plus /> Add shipment
                                    </Button>
                                }
                                form={storeShipment.form(ids)}
                                title="Add shipment"
                                submitLabel="Add"
                                className="sm:max-w-2xl"
                                fields={({ errors }) => (
                                    <ShipmentFormFields
                                        errors={errors}
                                        shipmentDirections={shipmentDirections}
                                    />
                                )}
                            />
                        </div>
                        {shipments.length === 0 ? (
                            <EmptyState icon={Truck} title="No shipments yet" />
                        ) : (
                            <div className="rounded-xl border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Direction</TableHead>
                                            <TableHead>Carrier</TableHead>
                                            <TableHead>Shipped</TableHead>
                                            <TableHead className="text-right">
                                                Cost
                                            </TableHead>
                                            <TableHead className="w-20" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {shipments.map((shipment) => (
                                            <TableRow key={shipment.id}>
                                                <TableCell>
                                                    {shipment.directionLabel}
                                                </TableCell>
                                                <TableCell>
                                                    {shipment.carrier ?? '—'}
                                                    {shipment.tracking_number ? (
                                                        <span className="text-muted-foreground block font-mono text-xs">
                                                            {
                                                                shipment.tracking_number
                                                            }
                                                        </span>
                                                    ) : null}
                                                </TableCell>
                                                <TableCell>
                                                    {formatDate(
                                                        shipment.shipped_at,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {formatMoney(
                                                        shipment.amount,
                                                        currency,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex justify-end gap-1">
                                                        <FormDialog
                                                            trigger={
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label="Edit shipment"
                                                                >
                                                                    <Pencil />
                                                                </Button>
                                                            }
                                                            form={updateShipment.form(
                                                                [
                                                                    slug,
                                                                    submission.id,
                                                                    shipment.id,
                                                                ],
                                                            )}
                                                            title="Edit shipment"
                                                            submitLabel="Save"
                                                            className="sm:max-w-2xl"
                                                            fields={({
                                                                errors,
                                                            }) => (
                                                                <ShipmentFormFields
                                                                    shipment={
                                                                        shipment
                                                                    }
                                                                    errors={
                                                                        errors
                                                                    }
                                                                    shipmentDirections={
                                                                        shipmentDirections
                                                                    }
                                                                />
                                                            )}
                                                        />
                                                        <ConfirmDeleteDialog
                                                            form={destroyShipment.form(
                                                                [
                                                                    slug,
                                                                    submission.id,
                                                                    shipment.id,
                                                                ],
                                                            )}
                                                            title="Delete shipment?"
                                                            description="The shipping total will be recalculated."
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label="Delete shipment"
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
                </div>
            </div>
        </>
    );
}

SubmissionsShow.layout = (props: {
    currentTeam: { slug: string };
    submission: SubmissionSummary;
}) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
        {
            title: `#${props.submission.id}`,
            href: show([props.currentTeam.slug, props.submission.id]),
        },
    ],
});
