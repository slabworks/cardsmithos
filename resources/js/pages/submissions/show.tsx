import { Head, Link, useRemember } from '@inertiajs/react';
import { Check, Copy, FileText, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import SubmissionBilling from '@/components/submissions/submission-billing';
import SubmissionCards from '@/components/submissions/submission-cards';
import SubmissionDetails from '@/components/submissions/submission-details';
import SubmissionShipping from '@/components/submissions/submission-shipping';
import WorkspaceTabs from '@/components/submissions/workspace-tabs';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { destroy, index, show } from '@/routes/submissions';
import { create as createInvoice } from '@/routes/submissions/invoice';
import { store as regeneratePortalLink } from '@/routes/submissions/portal-link';
import { create as createWaiver } from '@/routes/waivers';
import type { SubmissionSummary, SubmissionWorkspaceProps } from '@/types';

export default function SubmissionsShow(props: SubmissionWorkspaceProps) {
    const { submission, customer, cards, shipments, totals, shop } = props;
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const [activeTab, setActiveTab] = useRemember(
        'cards',
        `submission:${submission.id}:tab`,
    );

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

                <div className="bg-muted/30 flex flex-wrap gap-x-6 gap-y-2 rounded-xl border px-4 py-3 text-sm">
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
                </div>
                <WorkspaceTabs
                    label="Submission sections"
                    value={activeTab}
                    onValueChange={setActiveTab}
                    tabs={[
                        {
                            value: 'cards',
                            label: `Cards (${cards.length})`,
                            content: <SubmissionCards {...props} />,
                        },
                        {
                            value: 'details',
                            label: 'Details',
                            content: (
                                <div className="space-y-6">
                                    <SubmissionDetails {...props} />
                                    <div className="flex justify-end">
                                        {' '}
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
                            ),
                        },
                        {
                            value: 'billing',
                            label: 'Billing',
                            content: <SubmissionBilling {...props} />,
                        },
                        {
                            value: 'shipping',
                            label: `Shipping (${shipments.length})`,
                            content: <SubmissionShipping {...props} />,
                        },
                    ]}
                />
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
                await navigator.clipboard.writeText(url);
                setCopied(true);
                setTimeout(() => setCopied(false), 1500);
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
