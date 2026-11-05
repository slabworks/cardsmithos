import { Head, Link, useForm } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { show } from '@/routes/customers';
import { store } from '@/routes/customers/communications';
import { create as createInvoice } from '@/routes/submissions/invoice';

type Props = {
    customer: { id: number; name: string; email: string | null };
    submissions: {
        id: number;
        status: string;
        createdAt: string | null;
        invoice: {
            currency: string;
            fees: number;
            shipping: number;
            paid: number;
            taxRate: number;
            tax: number;
            total: number;
            balance: number;
            credit: number;
            unpricedCards: number;
        };
    }[];
};

const options = [
    {
        type: 'received',
        title: 'Package received',
        description:
            'Your package has been received and your cards are in the queue. You will be in contact with progress.',
    },
    {
        type: 'progress',
        title: 'Progress on your cards',
        description:
            'There is progress on your cards. Please check your customer portal for the latest updates and photos.',
    },
    {
        type: 'finished',
        title: 'Your cards are finished',
        description:
            'Your cards are finished! You will be in contact with next steps. Includes your name and email address.',
    },
    {
        type: 'shipped',
        title: 'Package shipped',
        description:
            'Your package has been shipped. Includes the tracking number you provide and your contact details.',
    },
    {
        type: 'invoice',
        title: 'Estimated invoice',
        description:
            'Includes current card fees, recorded shipping, additional costs, tax, payments received, and the estimated balance due.',
    },
] as const;

export default function Communications({ customer, submissions }: Props) {
    const slug = useCurrentTeamSlug();
    const form = useForm({
        submission_id: String(submissions[0]?.id ?? ''),
        type: 'received',
        email: '',
        tracking_number: '',
        additional_fees: '0',
        shipping_needed: '0',
    });
    const selected = submissions.find(
        (submission) => String(submission.id) === form.data.submission_id,
    );
    const invoice = selected?.invoice;
    const roundMoney = (value: number) =>
        Math.round((value + Number.EPSILON) * 100) / 100;
    const subtotal = roundMoney(
        (invoice?.fees ?? 0) +
            (invoice?.shipping ?? 0) +
            Math.max(0, Number(form.data.additional_fees) || 0) +
            Math.max(0, Number(form.data.shipping_needed) || 0),
    );
    const taxableFees = roundMoney(
        (invoice?.fees ?? 0) +
            Math.max(0, Number(form.data.additional_fees) || 0),
    );
    const tax = roundMoney((taxableFees * (invoice?.taxRate ?? 0)) / 100);
    const total = roundMoney(subtotal + tax);
    const balance = roundMoney(total - (invoice?.paid ?? 0));
    const money = (amount: number) =>
        new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency: invoice?.currency ?? 'USD',
        }).format(amount);
    const unavailable = !customer.email || submissions.length === 0;

    return (
        <>
            <Head title={`Communication Portal · ${customer.name}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Communication Portal"
                        description={`Ready-to-send emails for ${customer.name} · ${customer.email ?? 'No email address'}`}
                    />
                    <Button variant="outline" asChild>
                        <Link href={show([slug, customer.id])}>
                            Back to customer
                        </Link>
                    </Button>
                </div>
                {unavailable && (
                    <p role="alert" className="text-destructive text-sm">
                        Add an email address and a submission to this customer
                        before sending.
                    </p>
                )}
                <InputError message={form.errors.email} />
                <InputError message={form.errors.submission_id} />
                <p className="text-muted-foreground text-sm">
                    Each email includes the latest submission’s customer portal
                    link. Replies go to your email address. Sending an email
                    does not change the submission status.
                </p>
                <InputError message={form.errors.type} />
                <div className="grid gap-4 md:grid-cols-2">
                    {options
                        .filter((option): boolean => option.type !== 'invoice')
                        .map((option) => (
                            <Card key={option.type}>
                                <CardHeader>
                                    <CardTitle>{option.title}</CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-col gap-4">
                                    <p className="text-muted-foreground text-sm">
                                        {option.description}
                                    </p>
                                    {option.type === 'shipped' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="tracking_number">
                                                Tracking number
                                            </Label>
                                            <Input
                                                id="tracking_number"
                                                value={
                                                    form.data.tracking_number
                                                }
                                                maxLength={255}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'tracking_number',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={
                                                    form.errors.tracking_number
                                                }
                                            />
                                        </div>
                                    )}
                                    {option.type === 'invoice' && (
                                        <>
                                            {invoice && selected && (
                                                <div
                                                    className="flex flex-col gap-3"
                                                    aria-live="polite"
                                                >
                                                    <p className="font-medium">
                                                        Submission #
                                                        {selected.id} ·{' '}
                                                        {invoice.currency}
                                                    </p>
                                                    <dl className="grid grid-cols-2 gap-2 text-sm">
                                                        <dt>Card fees</dt>
                                                        <dd className="text-right">
                                                            {money(
                                                                invoice.fees,
                                                            )}
                                                        </dd>
                                                        <dt>
                                                            Recorded shipping
                                                        </dt>
                                                        <dd className="text-right">
                                                            {money(
                                                                invoice.shipping,
                                                            )}
                                                        </dd>
                                                        <dt>
                                                            Additional fees and
                                                            shipping
                                                        </dt>
                                                        <dd className="text-right">
                                                            {money(
                                                                subtotal -
                                                                    invoice.fees -
                                                                    invoice.shipping,
                                                            )}
                                                        </dd>
                                                        <dt>
                                                            Tax (
                                                            {invoice.taxRate}%)
                                                        </dt>
                                                        <dd className="text-right">
                                                            {money(tax)}
                                                        </dd>
                                                        <dt>Estimated total</dt>
                                                        <dd className="text-right">
                                                            {money(total)}
                                                        </dd>
                                                        <dt>
                                                            Payments received
                                                        </dt>
                                                        <dd className="text-right">
                                                            {money(
                                                                invoice.paid,
                                                            )}
                                                        </dd>
                                                        <dt className="font-semibold">
                                                            Estimated owed
                                                        </dt>
                                                        <dd className="text-right font-semibold">
                                                            {money(
                                                                Math.max(
                                                                    0,
                                                                    balance,
                                                                ),
                                                            )}
                                                        </dd>
                                                        {balance < 0 && (
                                                            <>
                                                                <dt>
                                                                    Credit
                                                                    remaining
                                                                </dt>
                                                                <dd className="text-right">
                                                                    {money(
                                                                        -balance,
                                                                    )}
                                                                </dd>
                                                            </>
                                                        )}
                                                    </dl>
                                                    {invoice.unpricedCards >
                                                        0 && (
                                                        <p className="text-muted-foreground text-sm">
                                                            {
                                                                invoice.unpricedCards
                                                            }{' '}
                                                            card(s) have no
                                                            estimated fee and
                                                            are excluded.
                                                        </p>
                                                    )}
                                                    <Link
                                                        className="text-sm underline"
                                                        href={createInvoice([
                                                            slug,
                                                            selected.id,
                                                        ])}
                                                    >
                                                        Open submission invoice
                                                        builder
                                                    </Link>
                                                </div>
                                            )}
                                            <p className="text-muted-foreground text-sm">
                                                Only add costs that are not
                                                already recorded. Shop tax
                                                applies to fees and shipping.
                                                Unpriced cards and shipping are
                                                excluded and flagged in the
                                                email.
                                            </p>
                                            <div className="grid gap-2">
                                                <Label htmlFor="additional_fees">
                                                    Additional fees
                                                </Label>
                                                <Input
                                                    id="additional_fees"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={
                                                        form.data
                                                            .additional_fees
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'additional_fees',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        form.errors
                                                            .additional_fees
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="shipping_needed">
                                                    Additional shipping needed
                                                </Label>
                                                <Input
                                                    id="shipping_needed"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    value={
                                                        form.data
                                                            .shipping_needed
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            'shipping_needed',
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        form.errors
                                                            .shipping_needed
                                                    }
                                                />
                                            </div>
                                        </>
                                    )}
                                    <Button
                                        className="self-start"
                                        disabled={
                                            unavailable || form.processing
                                        }
                                        onClick={() => {
                                            form.transform((data) => ({
                                                ...data,
                                                type: option.type,
                                            }));
                                            form.post(
                                                store.url([slug, customer.id]),
                                                { preserveScroll: true },
                                            );
                                        }}
                                    >
                                        {form.processing
                                            ? 'Sending…'
                                            : `Send ${option.title.toLowerCase()}`}
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                </div>
            </div>
        </>
    );
}
