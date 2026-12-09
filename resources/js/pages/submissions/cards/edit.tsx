import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import InquiryDetails from '@/components/estimates/inquiry-details';
import Heading from '@/components/heading';
import {
    SectionTabLabel,
    sectionTabClassName,
    sectionTabListClassName,
} from '@/components/section-tabs';
import { StatusBadge } from '@/components/status-badge';
import CardCustomerFacingFields from '@/components/submissions/card-customer-facing-fields';
import CardFormFields from '@/components/submissions/card-form-fields';
import CardPhotoWorkspace from '@/components/submissions/card-photo-workspace';
import * as repairDatabase from '@/routes/repair-bible';
import CardTreatments from '@/components/submissions/card-treatments';
import CardRepairSteps from '@/components/submissions/card-repair-steps';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { index, show } from '@/routes/submissions';
import { edit, update } from '@/routes/submissions/cards';
import type { Card, SubmissionWorkspaceProps } from '@/types';
import type { EstimateInquiryDetails } from '@/types/estimate';

type Props = Pick<
    SubmissionWorkspaceProps,
    | 'submission'
    | 'shop'
    | 'tcgs'
    | 'catalogGames'
    | 'cardStatuses'
    | 'cardConditions'
    | 'rateTypes'
    | 'customerCardStatuses'
    | 'customerPhotoKinds'
    | 'treatmentStages'
> & { card: Card; inquiryDetails: EstimateInquiryDetails | null };

const sections = [
    { id: 'details', label: 'Details' },
    { id: 'repair-steps', label: 'Repair steps' },
    { id: 'treatments', label: 'Treatments' },
    { id: 'photos', label: 'Photos' },
] as const;

export default function CardEdit(props: Props) {
    const { card, submission, shop } = props;
    const slug = useCurrentTeamSlug();
    const source = usePage().props.inquiriesEnabled
        ? props.inquiryDetails
        : null;
    const inquiryDetails =
        source &&
        (source.notes || source.issueLabels.length || source.photos.length)
            ? source
            : null;
    const [section, setSection] =
        useState<(typeof sections)[number]['id']>('details');
    useEffect(() => {
        function readSection() {
            const hash = window.location.hash.slice(1);
            setSection(
                sections.find((item) => item.id === hash)?.id ?? 'details',
            );
        }
        readSection();
        window.addEventListener('hashchange', readSection);
        return () => window.removeEventListener('hashchange', readSection);
    }, [card.id]);

    const [now, setNow] = useState<number | null>(null);
    useEffect(() => {
        const tick = () => setNow(Date.now());
        tick();
        const timer = window.setInterval(tick, 30000);
        return () => window.clearInterval(timer);
    }, []);

    return (
        <>
            <Head title={card.name} />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={card.name}
                            description={`Submission #${submission.id} · ${card.tcgLabel}${card.collector_number ? ` · ${card.collector_number}` : ''}`}
                        />
                        <StatusBadge color={card.statusColor}>
                            {card.statusLabel}
                        </StatusBadge>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={show.url([slug, submission.id]) + '#cards'}>
                            <ArrowLeft /> Back to submission
                        </Link>
                    </Button>
                </div>

                <nav
                    aria-label="Card sections"
                    className={cn(
                        sectionTabListClassName,
                        'justify-between sm:justify-start',
                    )}
                >
                    {sections.map(({ id, label }) => (
                        <a
                            key={id}
                            href={`#${id}`}
                            aria-current={
                                section === id ? 'location' : undefined
                            }
                            className={sectionTabClassName(section === id)}
                            onClick={(event) => {
                                if (
                                    event.metaKey ||
                                    event.ctrlKey ||
                                    event.shiftKey ||
                                    event.altKey
                                )
                                    return;
                                event.preventDefault();
                                setSection(id);
                                window.history.replaceState(
                                    window.history.state,
                                    '',
                                    `#${id}`,
                                );
                            }}
                        >
                            <SectionTabLabel
                                label={label}
                                shortLabel={
                                    id === 'repair-steps' ? 'Repair' : undefined
                                }
                            />
                        </a>
                    ))}
                </nav>
                {!submission.waiverSigned && section !== 'photos' && (
                    <Alert>
                        <AlertTitle>Waiting on the service waiver</AlertTitle>
                        <AlertDescription>
                            The customer must sign the waiver before work or
                            treatment can start.
                        </AlertDescription>
                    </Alert>
                )}

                <section
                    id="details"
                    hidden={section !== 'details'}
                    aria-labelledby="card-details-title"
                    className="min-w-0 scroll-mt-6 space-y-4 rounded-xl border p-4 md:p-6"
                >
                    <h2
                        id="card-details-title"
                        className="text-lg font-semibold"
                    >
                        Card details
                    </h2>
                    <Form
                        {...update.form([slug, submission.id, card.id])}
                        options={{ preserveScroll: true }}
                        setDefaultsOnSuccess
                        className="space-y-6"
                    >
                        {({ errors, processing, recentlySuccessful }) => (
                            <>
                                <CardFormFields
                                    card={card}
                                    errors={errors}
                                    tcgs={props.tcgs}
                                    catalogGames={props.catalogGames}
                                    cardStatuses={props.cardStatuses}
                                    cardConditions={props.cardConditions}
                                    rateTypes={props.rateTypes}
                                    waiverSigned={submission.waiverSigned}
                                    shop={shop}
                                />
                                <CardCustomerFacingFields
                                    card={card}
                                    errors={errors}
                                    customerCardStatuses={
                                        props.customerCardStatuses
                                    }
                                />
                                <div className="flex items-center gap-3">
                                    <Button type="submit" disabled={processing}>
                                        Save details
                                    </Button>
                                    {recentlySuccessful && (
                                        <p
                                            role="status"
                                            className="text-muted-foreground text-sm"
                                        >
                                            Saved.
                                        </p>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </section>
                <section
                    id="treatments"
                    hidden={section !== 'treatments'}
                    aria-labelledby="card-treatments-title"
                    className="min-w-0 scroll-mt-6 space-y-4 rounded-xl border p-4 md:p-6"
                >
                    <div className="space-y-1">
                        <h2
                            id="card-treatments-title"
                            className="text-lg font-semibold"
                        >
                            Treatments
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Record techniques in the order used and set
                            reminders for follow-up.
                        </p>
                    </div>
                    {card.sharedAttemptId ? (
                        <a
                            className="underline"
                            href={repairDatabase.show.url(card.sharedAttemptId)}
                        >
                            View shared repair
                        </a>
                    ) : (
                        ['complete', 'repaired', 'failed'].includes(
                            card.status,
                        ) && (
                            <a
                                className="underline"
                                href={repairDatabase.index.url({
                                    query: { source_card_id: card.id },
                                })}
                            >
                                Share to repair database
                            </a>
                        )
                    )}
                    <CardTreatments
                        card={card}
                        submission={submission}
                        now={now}
                    />
                </section>
                <div hidden={section !== 'repair-steps'} className="space-y-4">
                    {section === 'repair-steps' && inquiryDetails && (
                        <InquiryDetails details={inquiryDetails} />
                    )}
                    <CardRepairSteps card={card} submission={submission} />
                </div>
                <section
                    id="photos"
                    hidden={section !== 'photos'}
                    aria-labelledby="card-photos-title"
                    className="min-w-0 scroll-mt-6 space-y-4 rounded-xl border p-4 md:p-6"
                >
                    <div className="space-y-1">
                        <h2
                            id="card-photos-title"
                            className="text-lg font-semibold"
                        >
                            Photos
                        </h2>
                        <p className="text-muted-foreground text-sm">
                            Keep reference photos private, or share progress and
                            issue marks with the customer.
                        </p>
                    </div>
                    <CardPhotoWorkspace
                        slug={slug}
                        submissionId={submission.id}
                        card={card}
                        kinds={props.customerPhotoKinds}
                        inquiryDetails={inquiryDetails}
                    />
                </section>
            </div>
        </>
    );
}

CardEdit.layout = (props: Props & { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
        {
            title: `#${props.submission.id}`,
            href: show([props.currentTeam.slug, props.submission.id]),
        },
        {
            title: props.card.name,
            href: edit([
                props.currentTeam.slug,
                props.submission.id,
                props.card.id,
            ]),
        },
    ],
});
