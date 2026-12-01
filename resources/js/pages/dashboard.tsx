import { Form, Head, Link } from '@inertiajs/react';
import {
    FileSignature,
    Layers,
    Package,
    Plus,
    Receipt,
    Search,
    TrendingUp,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useState } from 'react';
import PendingInvitationsModal from '@/components/pending-invitations-modal';
import RevenueProjectionChart, {
    type RevenueProjection,
} from '@/components/revenue-projection-chart';
import SubmissionProfitWidget, {
    type SubmissionProfit,
} from '@/components/submission-profit-widget';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { Input } from '@/components/ui/input';
import { index as cards } from '@/routes/cards';
import { formatMoney } from '@/lib/format';
import { dashboard } from '@/routes';
import { index as customers } from '@/routes/customers';
import { index as expenses } from '@/routes/expenses';
import { create as createEstimate } from '@/routes/estimates';
import { index as payments } from '@/routes/payments';
import { index } from '@/routes/submissions';
import { index as waivers } from '@/routes/waivers';
import type { DashboardInvitation, DashboardStats } from '@/types';

type Props = {
    pendingInvitations?: DashboardInvitation[];
    stats: DashboardStats;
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
    currency,
    revenueProjection,
    submissionProfit,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [showInvitations, setShowInvitations] = useState(
        pendingInvitations.length > 0,
    );

    return (
        <>
            <Head title="Dashboard" />
            <PendingInvitationsModal
                invitations={pendingInvitations}
                open={pendingInvitations.length > 0 && showInvitations}
                onOpenChange={setShowInvitations}
            />

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="sr-only">Dashboard</h1>
                    <Form
                        {...index.form(slug)}
                        role="search"
                        className="relative max-w-2xl min-w-0 flex-1 basis-72"
                    >
                        <Input
                            type="search"
                            name="search"
                            maxLength={255}
                            aria-label="Find a submission"
                            placeholder="Submission #, customer, card, or tracking"
                            className="h-10 pr-11"
                        />
                        <Button
                            type="submit"
                            size="icon"
                            variant="ghost"
                            aria-label="Search submissions"
                            className="absolute top-1/2 right-0.5 -translate-y-1/2"
                        >
                            <Search aria-hidden="true" />
                        </Button>
                    </Form>
                    <Button asChild size="lg">
                        <Link href={createEstimate(slug)}>
                            <Plus /> New estimate
                        </Link>
                    </Button>
                </header>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <StatCard
                        label="Open submissions"
                        value={stats.openSubmissions}
                        icon={Package}
                        href={index(slug, { query: { status: 'open' } })}
                    />
                    <StatCard
                        label="Cards in progress"
                        value={stats.cardsInProgress}
                        icon={Layers}
                        href={cards(slug, { query: { status: 'in_progress' } })}
                    />
                    <StatCard
                        label="Awaiting waiver"
                        value={stats.unsignedWaivers}
                        icon={FileSignature}
                        href={waivers(slug, { query: { status: 'unsigned' } })}
                    />
                    <StatCard
                        label={`Revenue this month (${currency})`}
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
                                Net revenue collected in {currency} this month,
                                projected at the current daily pace.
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
