import { Link } from '@inertiajs/react';
import { ChevronRight, FileSignature } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import { formatDate } from '@/lib/format';
import { show } from '@/routes/submissions';
import type { SubmissionSummary } from '@/types';

export default function SubmissionsTable({
    submissions,
    slug,
}: {
    submissions: (SubmissionSummary & { cardNames?: string[] })[];
    slug: string;
}) {
    return (
        <ul className="bg-card divide-y overflow-hidden rounded-xl border">
            {submissions.map((submission) => (
                <li key={submission.id}>
                    <Link
                        href={show([slug, submission.id])}
                        className="hover:bg-muted/50 focus-visible:bg-muted group focus-visible:outline-ring grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 p-4 sm:grid-cols-[5rem_minmax(0,2fr)_minmax(8rem,1fr)_auto_1rem]"
                    >
                        <span className="text-muted-foreground font-mono text-sm">
                            #{submission.id}
                        </span>
                        <div className="col-start-1 row-start-2 min-w-0 sm:col-start-auto sm:row-auto">
                            <span className="block truncate font-semibold">
                                {submission.customer?.name ?? 'Customer'}
                            </span>
                            <span className="text-muted-foreground block truncate text-sm">
                                {submission.cardNames?.length
                                    ? submission.cardNames.join(' · ')
                                    : `${submission.cardsCount} ${submission.cardsCount === 1 ? 'card' : 'cards'}`}
                                {submission.cardNames?.length &&
                                submission.cardsCount >
                                    submission.cardNames.length
                                    ? ` +${submission.cardsCount - submission.cardNames.length}`
                                    : ''}
                            </span>
                        </div>
                        <div className="col-start-2 row-start-1 flex flex-col items-end gap-1.5 sm:col-start-auto sm:row-auto sm:items-start">
                            <StatusBadge color={submission.statusColor}>
                                {submission.statusLabel}
                            </StatusBadge>
                            {!submission.waiverSigned &&
                                (submission.status === 'pending' ||
                                    submission.status === 'in_progress') && (
                                    <span className="flex items-center gap-1 text-xs text-amber-700 dark:text-amber-300">
                                        <FileSignature className="size-3" />{' '}
                                        Waiver needed
                                    </span>
                                )}
                        </div>
                        <time
                            dateTime={submission.createdAt ?? undefined}
                            className="text-muted-foreground text-right text-xs"
                        >
                            {formatDate(submission.createdAt)}
                        </time>
                        <ChevronRight
                            aria-hidden="true"
                            className="text-muted-foreground hidden size-4 sm:block"
                        />
                    </Link>
                </li>
            ))}
        </ul>
    );
}
