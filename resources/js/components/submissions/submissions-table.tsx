import { FileSignature } from 'lucide-react';
import ClickableTableRow from '@/components/clickable-table-row';
import { StatusBadge } from '@/components/status-badge';
import TableOpenCell from '@/components/table-open-cell';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDate } from '@/lib/format';
import { show } from '@/routes/submissions';
import type { SubmissionSummary } from '@/types';
import { Link } from '@inertiajs/react';

export default function SubmissionsTable({
    submissions,
    slug,
}: {
    submissions: SubmissionSummary[];
    slug: string;
}) {
    return (
        <div className="rounded-xl border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>#</TableHead>
                        <TableHead>Customer</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead>Waiver</TableHead>
                        <TableHead className="text-right">Cards</TableHead>
                        <TableHead>Created</TableHead>
                        <TableHead className="w-24">
                            <span className="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {submissions.map((submission) => (
                        <ClickableTableRow
                            key={submission.id}
                            href={show([slug, submission.id])}
                        >
                            <TableCell>
                                <Link
                                    href={show([slug, submission.id])}
                                    className="font-medium hover:underline"
                                >
                                    #{submission.id}
                                </Link>
                            </TableCell>
                            <TableCell>
                                {submission.customer?.name ?? '—'}
                            </TableCell>
                            <TableCell>
                                <StatusBadge color={submission.statusColor}>
                                    {submission.statusLabel}
                                </StatusBadge>
                            </TableCell>
                            <TableCell>
                                {submission.waiverSigned ? (
                                    <Badge variant="secondary">Signed</Badge>
                                ) : (
                                    <Badge
                                        variant="outline"
                                        className="text-amber-700 dark:text-amber-300"
                                    >
                                        <FileSignature />
                                        Awaiting signature
                                    </Badge>
                                )}
                            </TableCell>
                            <TableCell className="text-right">
                                {submission.cardsCount}
                            </TableCell>
                            <TableCell className="text-muted-foreground">
                                {formatDate(submission.createdAt)}
                            </TableCell>
                            <TableOpenCell href={show([slug, submission.id])} />
                        </ClickableTableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
