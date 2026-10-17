import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import CardPhotoWorkspace from '@/components/submissions/card-photo-workspace';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { index, show } from '@/routes/submissions';
import { index as photosIndex } from '@/routes/submissions/cards/photos';
import type { Card, Option, SubmissionSummary } from '@/types';

type Props = {
    submission: SubmissionSummary;
    card: Card;
    customerPhotoKinds: Option[];
};

export default function SubmissionCardPhotos({
    submission,
    card,
    customerPhotoKinds,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={`${card.name} · Photos`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`${card.name} · Photos`}
                        description="Keep reference photos private, or share progress and issue marks with the customer."
                    />
                    <Button variant="outline" asChild>
                        <Link href={show([slug, submission.id])}>
                            <ArrowLeft />
                            Back to submission
                        </Link>
                    </Button>
                </div>

                <CardPhotoWorkspace
                    slug={slug}
                    submissionId={submission.id}
                    card={card}
                    kinds={customerPhotoKinds}
                />
            </div>
        </>
    );
}

SubmissionCardPhotos.layout = (props: {
    currentTeam: { slug: string };
    submission: SubmissionSummary;
    card: Card;
}) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
        {
            title: `#${props.submission.id}`,
            href: show([props.currentTeam.slug, props.submission.id]),
        },
        {
            title: `${props.card.name} photos`,
            href: photosIndex([
                props.currentTeam.slug,
                props.submission.id,
                props.card.id,
            ]),
        },
    ],
});
