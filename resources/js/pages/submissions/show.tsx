import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    ChevronDown,
    Copy,
    FileText,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import FormField from '@/components/form-field';
import { StatusBadge } from '@/components/status-badge';
import FormDialog from '@/components/submissions/form-dialog';
import SubmissionBilling from '@/components/submissions/submission-billing';
import SubmissionCards from '@/components/submissions/submission-cards';
import SubmissionDetails from '@/components/submissions/submission-details';
import SubmissionShipping from '@/components/submissions/submission-shipping';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as showCustomer } from '@/routes/customers';
import { destroy, index, show, update } from '@/routes/submissions';
import { edit as editCard } from '@/routes/submissions/cards';
import { create as createInvoice } from '@/routes/submissions/invoice';
import { store as regeneratePortalLink } from '@/routes/submissions/portal-link';
import type { SubmissionSummary, SubmissionWorkspaceProps } from '@/types';

const stages = [
    { key: 'intake', label: 'Intake & waiver', shortLabel: 'Intake' },
    { key: 'cards', label: 'Cards & repairs', shortLabel: 'Cards' },
    { key: 'billing', label: 'Billing', shortLabel: 'Billing' },
    { key: 'return', label: 'Return & finish', shortLabel: 'Return' },
] as const;

type Stage = (typeof stages)[number]['key'];

export default function SubmissionsShow(props: SubmissionWorkspaceProps) {
    const { submission, customer, waiver, cards, shipments, totals, shop } =
        props;
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const closed =
        submission.status === 'complete' || submission.status === 'cancelled';
    const remaining = cards.filter((card) =>
        ['pending', 'in_progress'].includes(card.status),
    ).length;
    const unpriced = cards.filter((card) => card.estimated_fee === null);
    const balance = Number(totals.balance);
    const formattedBalance = formatMoney(totals.balance, shop.currency);
    const returned = shipments.find(
        (shipment) => shipment.direction === 'outbound' && shipment.hasShipped,
    );
    const recommended: Stage = closed
        ? 'return'
        : !submission.waiverSigned
          ? 'intake'
          : !cards.length || remaining
            ? 'cards'
            : balance > 0 || unpriced.length > 0
              ? 'billing'
              : 'return';

    const [selected, setSelected] = useState<Stage | null>(null);
    useEffect(() => {
        function readStage() {
            const hash = window.location.hash.slice(1);
            const stage = hash.startsWith('card-')
                ? 'cards'
                : stages.find((item) => item.key === hash)?.key;
            setSelected(stage ?? null);
        }
        readStage();
        window.addEventListener('hashchange', readStage);
        return () => window.removeEventListener('hashchange', readStage);
    }, [submission.id]);
    const active = selected ?? recommended;
    useEffect(() => {
        if (active === 'cards' && window.location.hash.startsWith('#card-')) {
            document
                .getElementById(window.location.hash.slice(1))
                ?.scrollIntoView({ block: 'center' });
        }
    }, [active, submission.id]);
    const position = stages.findIndex((stage) => stage.key === active);
    const previous = stages[position - 1];
    const next = stages[position + 1];
    const summaries: Record<Stage, string> = {
        intake: waiver?.statusLabel ?? 'Waiver needed',
        cards: cards.length
            ? `${cards.length - remaining} of ${cards.length} finished`
            : 'No cards yet',
        billing:
            balance > 0
                ? `${formattedBalance} due`
                : balance < 0
                  ? 'Customer credit'
                  : 'No balance due',
        return: closed
            ? submission.statusLabel
            : returned
              ? 'Shipped'
              : 'Awaiting handoff',
    };

    return (
        <>
            <Head title={`Submission #${submission.id}`} />
            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-7">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0 space-y-1">
                        <div className="text-muted-foreground flex items-center gap-2 text-sm">
                            <span>Submission #{submission.id}</span>
                            <StatusBadge color={submission.statusColor}>
                                {submission.statusLabel}
                            </StatusBadge>
                        </div>
                        <h1 className="text-3xl font-semibold tracking-tight">
                            <Link
                                href={showCustomer([slug, customer.id])}
                                className="hover:underline"
                            >
                                {customer.name}
                            </Link>
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            Opened {formatDate(submission.createdAt)}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {submission.portalUrl && (
                            <CopyPortalLinkButton url={submission.portalUrl} />
                        )}
                        <FormDialog
                            form={update.form(ids)}
                            title="Change submission status"
                            submitLabel="Save status"
                            trigger={
                                <Button variant="outline">
                                    Change status <ChevronDown />
                                </Button>
                            }
                            fields={({ errors }) => (
                                <FormField
                                    id="submission-status"
                                    label="Status"
                                    error={errors.status}
                                >
                                    <NativeSelect
                                        id="submission-status"
                                        name="status"
                                        defaultValue={submission.status}
                                    >
                                        {props.submissionStatuses.map(
                                            (option) => (
                                                <option
                                                    key={option.value}
                                                    value={option.value}
                                                    disabled={
                                                        !submission.waiverSigned &&
                                                        [
                                                            'in_progress',
                                                            'complete',
                                                        ].includes(option.value)
                                                    }
                                                >
                                                    {option.label}
                                                </option>
                                            ),
                                        )}
                                    </NativeSelect>
                                </FormField>
                            )}
                        />
                    </div>
                </header>
                <div>
                    <nav
                        aria-label="Submission stages"
                        className="flex justify-between gap-2 border-b sm:justify-start sm:gap-7"
                    >
                        {stages.map(({ key, label, shortLabel }) => (
                            <a
                                key={key}
                                href={`#${key}`}
                                aria-label={label}
                                aria-current={
                                    active === key ? 'step' : undefined
                                }
                                title={summaries[key]}
                                className={cn(
                                    'inline-flex min-h-11 items-center border-b-2 px-1 text-sm font-medium outline-offset-[-3px] transition-colors',
                                    active === key
                                        ? 'text-foreground border-current'
                                        : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                <span className="sm:hidden">{shortLabel}</span>
                                <span className="hidden sm:inline">
                                    {label}
                                </span>
                            </a>
                        ))}
                    </nav>
                    <div className="text-muted-foreground mt-2 flex flex-wrap items-baseline gap-x-4 gap-y-1 text-xs">
                        <span>{summaries[active]}</span>
                        {recommended !== active && !closed && (
                            <a
                                href={`#${recommended}`}
                                className="hover:text-foreground underline underline-offset-4"
                            >
                                Next up ·{' '}
                                {
                                    stages.find(
                                        (stage) => stage.key === recommended,
                                    )?.label
                                }
                            </a>
                        )}
                    </div>
                </div>

                <section
                    id={active}
                    aria-label={stages[position].label}
                    className="min-w-0 scroll-mt-4"
                >
                    <div hidden={active !== 'intake'}>
                        <SubmissionDetails {...props} />
                    </div>
                    {active === 'cards' && <SubmissionCards {...props} />}
                    {active === 'billing' && (
                        <div className="space-y-4">
                            <div className="flex items-center justify-between gap-3">
                                <h2 className="text-xl font-semibold">
                                    Billing
                                </h2>
                                <Button variant="outline" asChild>
                                    <Link href={createInvoice(ids)}>
                                        <FileText /> Create invoice
                                    </Link>
                                </Button>
                            </div>
                            {unpriced.length > 0 && (
                                <div className="bg-muted/40 flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm">
                                    <span>
                                        {unpriced.length}{' '}
                                        {unpriced.length === 1
                                            ? 'card has'
                                            : 'cards have'}{' '}
                                        no fee in this balance.
                                    </span>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link
                                            href={editCard([
                                                slug,
                                                submission.id,
                                                unpriced[0].id,
                                            ])}
                                        >
                                            Review {unpriced[0].name}{' '}
                                            <ArrowRight />
                                        </Link>
                                    </Button>
                                </div>
                            )}
                            <SubmissionBilling {...props} />
                        </div>
                    )}
                    {active === 'return' && (
                        <div className="space-y-6">
                            <SubmissionShipping {...props} />
                            <section className="bg-muted/40 flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5">
                                <div className="space-y-1">
                                    <h2 className="font-semibold">
                                        {closed
                                            ? `Submission ${submission.status}`
                                            : 'Finish this submission'}
                                    </h2>
                                    <p className="text-muted-foreground text-sm">
                                        {returned
                                            ? `Return shipment dated ${formatDate(returned.shipped_at)}.`
                                            : 'No return shipment has shipped yet.'}{' '}
                                        {balance > 0
                                            ? `${formattedBalance} outstanding.`
                                            : summaries.billing + '.'}
                                        {unpriced.length > 0 &&
                                            ` ${unpriced.length} ${unpriced.length === 1 ? 'card has' : 'cards have'} no fee recorded.`}
                                        {remaining > 0 &&
                                            ` ${remaining} ${remaining === 1 ? 'card is' : 'cards are'} still pending or in progress.`}
                                    </p>
                                    {!closed && !submission.waiverSigned && (
                                        <a
                                            className="text-sm underline"
                                            href="#intake"
                                        >
                                            Get the waiver signed before
                                            completing the submission.
                                        </a>
                                    )}
                                </div>
                                {!closed && submission.waiverSigned ? (
                                    <FormDialog
                                        trigger={
                                            <Button>
                                                <Check /> Mark complete
                                            </Button>
                                        }
                                        form={update.form(ids)}
                                        title="Complete this submission?"
                                        description="This closes active treatment timers. Payment and shipping records stay available."
                                        submitLabel="Mark complete"
                                        fields={({ errors }) => (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="status"
                                                    value="complete"
                                                />
                                                {errors.status && (
                                                    <p role="alert">
                                                        {errors.status}
                                                    </p>
                                                )}
                                            </>
                                        )}
                                    />
                                ) : (
                                    closed && (
                                        <Button variant="outline" asChild>
                                            <Link href={index(slug)}>
                                                Back to submissions{' '}
                                                <ArrowRight />
                                            </Link>
                                        </Button>
                                    )
                                )}
                            </section>
                        </div>
                    )}
                </section>
                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-4">
                    {previous ? (
                        <Button variant="ghost" asChild>
                            <a href={`#${previous.key}`}>
                                <ArrowLeft /> {previous.label}
                            </a>
                        </Button>
                    ) : (
                        <span />
                    )}
                    {next && (
                        <Button variant="outline" asChild>
                            <a href={`#${next.key}`}>
                                Continue to {next.label.toLowerCase()}{' '}
                                <ArrowRight />
                            </a>
                        </Button>
                    )}
                </div>
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="text-muted-foreground"
                        >
                            <ChevronDown /> Manage submission
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="mt-3 flex flex-wrap gap-2">
                        {submission.portalUrl && (
                            <ConfirmDeleteDialog
                                form={regeneratePortalLink.form(ids)}
                                title="Issue a new portal link?"
                                description="The shared link will stop working. Copy and send the new link to the customer."
                                confirmLabel="Issue new link"
                            >
                                <Button variant="outline">
                                    <RefreshCw /> Replace portal link
                                </Button>
                            </ConfirmDeleteDialog>
                        )}
                        <ConfirmDeleteDialog
                            form={destroy.form(ids)}
                            title="Delete this submission?"
                            description="Its cards, photos, payments, and shipments will be deleted."
                        >
                            <Button variant="destructive">
                                <Trash2 /> Delete submission
                            </Button>
                        </ConfirmDeleteDialog>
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
                    setTimeout(() => setCopied(false), 1500);
                } catch {
                    toast.error('Could not copy the customer portal link.');
                }
            }}
        >
            {copied ? <Check /> : <Copy />}
            {copied ? 'Copied' : 'Copy portal link'}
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
