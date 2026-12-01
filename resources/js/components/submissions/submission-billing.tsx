import { CreditCard, Pencil, Plus, Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import FormDialog from '@/components/submissions/form-dialog';
import PaymentFormFields from '@/components/submissions/payment-form-fields';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import {
    destroy as destroyPayment,
    store as storePayment,
    update as updatePayment,
} from '@/routes/submissions/payments';
import type { SubmissionWorkspaceProps } from '@/types';

type Props = Pick<
    SubmissionWorkspaceProps,
    'submission' | 'payments' | 'totals' | 'shop' | 'paymentMethods'
>;

export default function SubmissionBilling({
    submission,
    payments,
    totals,
    shop,
    paymentMethods,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const currency = shop.currency;

    return (
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(15rem,1fr)_minmax(0,2fr)]">
            <CardPanel>
                <CardHeader>
                    <CardTitle>Balance</CardTitle>
                </CardHeader>
                <CardContent>
                    <dl className="space-y-1 text-sm">
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Card fees</dt>
                            <dd>{formatMoney(totals.fees, currency)}</dd>
                        </div>
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Shipping</dt>
                            <dd>{formatMoney(totals.shipping, currency)}</dd>
                        </div>
                        {totals.taxRate > 0 && (
                            <div className="flex justify-between">
                                <dt className="text-muted-foreground">
                                    Tax ({totals.taxRate}%)
                                </dt>
                                <dd>{formatMoney(totals.tax, currency)}</dd>
                            </div>
                        )}
                        <div className="flex justify-between">
                            <dt className="text-muted-foreground">Paid</dt>
                            <dd>−{formatMoney(totals.paid, currency)}</dd>
                        </div>
                        <div className="flex justify-between border-t pt-1 font-medium">
                            <dt>
                                {Number(totals.balance) < 0
                                    ? 'Customer credit'
                                    : 'Balance due'}
                            </dt>
                            <dd>
                                {formatMoney(
                                    Math.abs(Number(totals.balance)),
                                    currency,
                                )}
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </CardPanel>
            <section className="space-y-3">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <Heading variant="small" title="Payments" />
                    <FormDialog
                        trigger={
                            <Button size="sm">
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
                    <EmptyState icon={CreditCard} title="No payments yet" />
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
                                            {formatDate(payment.paid_at)}
                                        </TableCell>
                                        <TableCell>
                                            {payment.methodLabel}
                                            {payment.reference ? (
                                                <span className="text-muted-foreground text-xs">
                                                    {' '}
                                                    · {payment.reference}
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
                                                    form={updatePayment.form([
                                                        slug,
                                                        submission.id,
                                                        payment.id,
                                                    ])}
                                                    title="Edit payment"
                                                    submitLabel="Save"
                                                    fields={({ errors }) => (
                                                        <PaymentFormFields
                                                            payment={payment}
                                                            errors={errors}
                                                            paymentMethods={
                                                                paymentMethods
                                                            }
                                                        />
                                                    )}
                                                />
                                                <ConfirmDeleteDialog
                                                    form={destroyPayment.form([
                                                        slug,
                                                        submission.id,
                                                        payment.id,
                                                    ])}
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
        </div>
    );
}
