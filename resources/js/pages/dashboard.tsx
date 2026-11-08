import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    FileSignature,
    Layers,
    Package,
    Plus,
    Receipt,
    TrendingUp,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useState } from 'react';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import RevenueProjectionChart, {
    type RevenueProjection,
} from '@/components/revenue-projection-chart';
import SubmissionProfitWidget, {
    type SubmissionProfit,
} from '@/components/submission-profit-widget';
import SubmissionsTable from '@/components/submissions/submissions-table';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatMoney } from '@/lib/format';
import { dashboard } from '@/routes';
import { show as billing } from '@/routes/billing';
import { index as customers } from '@/routes/customers';
import { index as expenses } from '@/routes/expenses';
import { index as payments } from '@/routes/payments';
import { create, index } from '@/routes/submissions';
import { index as waivers } from '@/routes/waivers';
import type {
    DashboardInvitation,
    DashboardStats,
    SubmissionSummary,
} from '@/types';

type Props = {
    pendingInvitations?: DashboardInvitation[];
    stats: DashboardStats;
    recentSubmissions: SubmissionSummary[];
    currency: string;
    revenueProjection: RevenueProjection;
    submissionProfit: SubmissionProfit;
};

function StatCard({
    label,
    value,
    icon: Icon,
    href,
}: {
    label: string;
    value: string | number;
    icon: LucideIcon;
    href?: ComponentProps<typeof Link>['href'];
}) {
    const body = (
        <CardHeader className="flex-row items-start justify-between">
            <div>
                <CardDescription>{label}</CardDescription>
                <CardTitle className="mt-1 text-2xl">{value}</CardTitle>
            </div>
            <Icon className="text-muted-foreground size-5" />
        </CardHeader>
    );

    return href ? (
        <Link href={href}>
            <CardPanel className="hover:bg-muted/40 transition-colors">
                {body}
            </CardPanel>
        </Link>
    ) : (
        <CardPanel>{body}</CardPanel>
    );
}

export default function Dashboard({
    pendingInvitations = [],
    stats,
    recentSubmissions,
    currency,
    revenueProjection,
    submissionProfit,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { billing: billingState } = usePage().props;
    const [showInvitations, setShowInvitations] = useState(
        pendingInvitations.length > 0,
    );

    const trialDaysLeft =
        billingState?.onTrial && billingState.trialEndsAt
            ? Math.max(
                  0,
                  Math.ceil(
                      (new Date(billingState.trialEndsAt).getTime() -
                          Date.now()) /
                          86_400_000,
                  ),
              )
            : null;

    return (
        <>
            <Head title="Dashboard" />
            <PendingInvitationsModal
                invitations={pendingInvitations}
                open={pendingInvitations.length > 0 && showInvitations}
                onOpenChange={setShowInvitations}
            />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Dashboard"
                        description="What's on the bench right now."
                    />
                    <Button asChild>
                        <Link href={create(slug)}>
                            <Plus /> New submission
                        </Link>
                    </Button>
                </div>

                {trialDaysLeft !== null ? (
                    <Alert>
                        <AlertTitle>
                            {trialDaysLeft === 0
                                ? 'Your trial ends today'
                                : `${trialDaysLeft} day${trialDaysLeft === 1 ? '' : 's'} left in your free trial`}
                        </AlertTitle>
                        <AlertDescription>
                            <span>
                                Subscribe any time to keep access after the
                                trial.{' '}
                                <Link
                                    href={billing(slug)}
                                    className="underline underline-offset-4"
                                >
                                    Manage billing
                                </Link>
                            </span>
                        </AlertDescription>
                    </Alert>
                ) : null}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <StatCard
                        label="Open submissions"
                        value={stats.openSubmissions}
                        icon={Package}
                        href={index(slug)}
                    />
                    <StatCard
                        label="Cards in progress"
                        value={stats.cardsInProgress}
                        icon={Layers}
                    />
                    <StatCard
                        label="Awaiting waiver"
                        value={stats.unsignedWaivers}
                        icon={FileSignature}
                        href={waivers(slug, { query: { status: 'unsigned' } })}
                    />
                    <StatCard
                        label="Revenue this month"
                        value={formatMoney(stats.revenueThisMonth, currency)}
                        icon={TrendingUp}
                        href={payments(slug)}
                    />
                    <StatCard
                        label="Expenses this month"
                        value={formatMoney(stats.expensesThisMonth, currency)}
                        icon={Receipt}
                        href={expenses(slug)}
                    />
                    <StatCard
                        label="Customers"
                        value={stats.customers}
                        icon={Users}
                        href={customers(slug)}
                    />
                </div>

                <CardPanel>
                    <CardHeader className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1">
                            <CardTitle>Projected monthly revenue</CardTitle>
                            <CardDescription>
                                Net revenue collected this month, projected at
                                the current daily pace.
                            </CardDescription>
                        </div>
                        <div className="text-left sm:text-right">
                            <p className="text-muted-foreground text-xs">
                                Projected month end
                            </p>
                            <p className="text-2xl font-semibold tracking-tight">
                                {formatMoney(
                                    revenueProjection.projectedTotal,
                                    currency,
                                )}
                            </p>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <RevenueProjectionChart
                            projection={revenueProjection}
                            currency={currency}
                        />
                        <div className="text-muted-foreground mt-3 flex items-center gap-5 text-xs">
                            <span className="flex items-center gap-2">
                                <span className="size-2 rounded-full bg-[var(--chart-1)]" />
                                Collected
                            </span>
                            <span className="flex items-center gap-2">
                                <span className="h-0 w-4 border-t-2 border-dashed border-[var(--chart-2)]" />
                                Projected
                            </span>
                        </div>
                    </CardContent>
                </CardPanel>

                <SubmissionProfitWidget
                    summary={submissionProfit}
                    currency={currency}
                    slug={slug}
                />

                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <Heading variant="small" title="Recent submissions" />
                        <Button variant="ghost" size="sm" asChild>
                            <Link href={index(slug)}>
                                View all <ArrowRight />
                            </Link>
                        </Button>
                    </div>
                    {recentSubmissions.length === 0 ? (
                        <EmptyState
                            icon={Package}
                            title="Nothing on the bench"
                            description="Create a submission when a customer sends cards in."
                            action={
                                <Button asChild>
                                    <Link href={create(slug)}>
                                        <Plus /> New submission
                                    </Link>
                                </Button>
                            }
                        />
                    ) : (
                        <SubmissionsTable
                            submissions={recentSubmissions}
                            slug={slug}
                        />
                    )}
                </section>
            </div>
        </>
    );
}

Dashboard.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
    ],
});
