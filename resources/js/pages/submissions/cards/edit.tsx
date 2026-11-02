import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import CardCustomerFacingFields from '@/components/submissions/card-customer-facing-fields';
import CardFormFields from '@/components/submissions/card-form-fields';
import CardPhotoWorkspace from '@/components/submissions/card-photo-workspace';
import CardTreatments from '@/components/submissions/card-treatments';
import CardRepairSteps from '@/components/submissions/card-repair-steps';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { index, show } from '@/routes/submissions';
import { edit, update } from '@/routes/submissions/cards';
import type { Card, SubmissionWorkspaceProps } from '@/types';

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
> & { card: Card };

export default function CardEdit(props: Props) {
    const { card, submission, shop } = props;
    const slug = useCurrentTeamSlug();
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
            <div className="flex flex-col gap-6 p-4 md:p-6">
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
                        <Link href={show([slug, submission.id])}>
                            <ArrowLeft /> Back to submission
                        </Link>
                    </Button>
                </div>

                <nav
                    aria-label="Card sections"
                    className="flex flex-wrap gap-4 border-b pb-3 text-sm"
                >
                    <a href="#details" className="hover:underline">
                        Details
                    </a>
                    <a href="#repair-steps" className="hover:underline">
                        Repair steps
                    </a>
                    <a href="#treatments" className="hover:underline">
                        Treatments
                    </a>
                    <a href="#photos" className="hover:underline">
                        Photos
                    </a>
                </nav>

                {!submission.waiverSigned && (
                    <Alert>
                        <AlertTitle>Waiting on the service waiver</AlertTitle>
                        <AlertDescription>
                            The customer must sign the waiver before work or
                            treatment can start.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                    <section
                        id="details"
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
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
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
                                Track stages and reminders separately from
                                billable work. Timers never finish a stage
                                automatically.
                            </p>
                        </div>
                        <CardTreatments
                            card={card}
                            submission={submission}
                            stages={props.treatmentStages}
                            now={now}
                        />
                    </section>
                </div>
                <CardRepairSteps card={card} submission={submission} />
                <section
                    id="photos"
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
