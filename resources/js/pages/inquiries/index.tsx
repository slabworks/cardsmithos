import { Head, Link, usePoll } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { show } from '@/routes/inquiries';
import type { Paginated } from '@/types';

type Inquiry = {
    id: number;
    name: string;
    email: string;
    inPersonDropOff: boolean;
    cardCount: number;
    confirmed: boolean;
    createdAt: string;
};

export default function InquiriesIndex({
    inquiries,
}: {
    inquiries: Paginated<Inquiry>;
}) {
    const slug = useCurrentTeamSlug();
    usePoll(30_000, { only: ['inquiries'] });
    return (
        <>
            <Head title="Inquiries" />
            <div className="space-y-6 p-4 md:p-6">
                <Heading
                    title="Inquiries"
                    description="Review customer cards and damage photos, then confirm matching waivers to connect their records."
                />
                {inquiries.data.length ? (
                    <div className="divide-y rounded-xl border">
                        {inquiries.data.map((inquiry) => (
                            <Link
                                key={inquiry.id}
                                href={show([slug, inquiry.id])}
                                className="hover:bg-muted flex flex-wrap items-center justify-between gap-4 p-4"
                            >
                                <div>
                                    <p className="font-medium">
                                        {inquiry.name}
                                    </p>
                                    <p className="text-muted-foreground text-sm">
                                        {inquiry.email}
                                    </p>
                                </div>
                                <p className="text-sm">
                                    {inquiry.cardCount} cards ·{' '}
                                    {inquiry.confirmed
                                        ? 'Linked'
                                        : 'Needs review'}{' '}
                                    · {formatDate(inquiry.createdAt)}
                                    {inquiry.inPersonDropOff &&
                                        ' · In-person drop-off'}
                                </p>
                            </Link>
                        ))}
                    </div>
                ) : (
                    <p className="text-muted-foreground">
                        No inquiries yet. Customers can start an inquiry from
                        your public shop profile.
                    </p>
                )}
                <Pagination paginator={inquiries} />
            </div>
        </>
    );
}
