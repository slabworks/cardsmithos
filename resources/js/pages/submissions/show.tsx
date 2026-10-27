import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    ChevronDown,
    Copy,
    FileText,
    Plus,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import Heading from '@/components/heading';
import { NativeSelect } from '@/components/ui/native-select';
import FormDialog from '@/components/submissions/form-dialog';
import PaymentFormFields from '@/components/submissions/payment-form-fields';
import SubmissionBilling from '@/components/submissions/submission-billing';
import SubmissionCards from '@/components/submissions/submission-cards';
import SubmissionDetails from '@/components/submissions/submission-details';
import SubmissionShipping from '@/components/submissions/submission-shipping';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { destroy, index, show, update } from '@/routes/submissions';
import { create as createInvoice } from '@/routes/submissions/invoice';
import { store as storePayment } from '@/routes/submissions/payments';
import { store as regeneratePortalLink } from '@/routes/submissions/portal-link';
import { create as createWaiver } from '@/routes/waivers';
import type { SubmissionSummary, SubmissionWorkspaceProps } from '@/types';

export default function SubmissionsShow(props: SubmissionWorkspaceProps) {
    const {
        submission,
        customer,
        cards,
        shipments,
        totals,
        shop,
        paymentMethods,
    } = props;
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const [status, setStatus] = useState(submission.status);

    useEffect(() => {
        setStatus(submission.status);
    }, [submission.status]);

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
                            <Link
                                href={showCustomer([slug, customer.id])}
                                className="text-sm hover:underline"
                            >
                                {customer.name}
                            </Link>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <div className="w-40">
                            <NativeSelect
                                id="submission-status"
                                aria-label="Submission status"
                                value={status}
                                onChange={(event) => {
                                    const nextStatus =
                                        event.currentTarget.value;
                                    setStatus(nextStatus);
                                    router.patch(
                                        update.patch(ids).url,
                                        { status: nextStatus },
                                        {
                                            preserveScroll: true,
                                            onError: () =>
                                                setStatus(submission.status),
                                        },
                                    );
                                }}
                            >
                                {props.submissionStatuses.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                        disabled={
                                            !waiverSigned &&
                                            [
                                                'in_progress',
                                                'complete',
                                            ].includes(option.value)
                                        }
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        {submission.portalUrl ? (
                            <>
                                <CopyPortalLinkButton
                                    url={submission.portalUrl}
                                />
                                <ConfirmDeleteDialog
                                    form={regeneratePortalLink.form(ids)}
                                    title="Issue a new portal link?"
                                    description="The link you've already shared will stop working. Copy and send the new one to the customer."
                                    confirmLabel="Issue new link"
                                >
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label="Issue a new portal link"
                                    >
                                        <RefreshCw />
                                    </Button>
                                </ConfirmDeleteDialog>
                            </>
                        ) : null}
                        <Button variant="outline" asChild>
                            <Link href={createInvoice(ids)}>
                                <FileText /> Invoice
                            </Link>
                        </Button>
                    </div>
                </div>

                {!waiverSigned ? (
                    <Alert>
                        <AlertTitle>Waiting on the service waiver</AlertTitle>
                        <AlertDescription>
                            This customer has no signed waiver on file. Cards
                            stay pending and the submission cannot move to "In
                            progress" until one is signed.
                            <Link
                                className="font-medium underline underline-offset-4"
                                href={createWaiver(slug, {
                                    query: { customer: customer.id },
                                })}
                            >
                                Issue waiver
                            </Link>
                        </AlertDescription>
                    </Alert>
                ) : null}

                <div className="bg-muted/30 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border px-4 py-3 text-sm">
                    <span>
                        <strong>{cards.length}</strong> cards
                    </span>
                    <span>
                        <strong>
                            {formatMoney(totals.balance, shop.currency)}
                        </strong>{' '}
                        balance due
                    </span>
                    <span className="text-muted-foreground">
                        {waiverSigned ? 'Waiver signed' : 'Waiver needed'}
                    </span>
                    <span className="text-muted-foreground">
                        {shipments.length} shipment
                        {shipments.length === 1 ? '' : 's'}
                    </span>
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

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <SubmissionCards {...props} />

                    <aside className="flex flex-col gap-6">
                        <SubmissionBilling {...props} />
                        <SubmissionShipping {...props} />
                    </aside>
                </div>

                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button variant="ghost" className="px-0">
                            <ChevronDown />
                            Details and danger zone
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="mt-4 space-y-6">
                        <SubmissionDetails {...props} />
                        <div className="flex justify-end">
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
                    </CollapsibleContent>
                </Collapsible>
            </div>
        </>
    );
}

function CopyPortalLinkButton({ url }: { url: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <Button
            type="button"
            variant="outline"
            onClick={async () => {
                try {
                    await navigator.clipboard.writeText(url);
                    setCopied(true);
                    toast.success('Portal link copied');
                    setTimeout(() => setCopied(false), 1500);
                } catch {
                    toast.error('Could not copy link');
                }
            }}
        >
            {copied ? <Check /> : <Copy />}
            {copied ? 'Copied' : 'Share Customer Portal'}
        </Button>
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
