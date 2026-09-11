import { Form, Head } from '@inertiajs/react';
import { CreditCard, ShieldCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDate } from '@/lib/format';
import { checkout, portal, show } from '@/routes/billing';
import type { BillingDetails } from '@/types';

type Props = {
    team: { name: string; slug: string };
    billing: BillingDetails;
    canManageBilling: boolean;
    checkoutStatus: string | null;
};

function statusLabel(billing: BillingDetails): string {
    if (billing.onTrial) {
        return 'Trial';
    }

    if (billing.onGracePeriod) {
        return 'Cancelling';
    }

    if (billing.subscribed) {
        return 'Active';
    }

    return 'Inactive';
}

export default function BillingShow({
    team,
    billing,
    canManageBilling,
    checkoutStatus,
}: Props) {
    const label = statusLabel(billing);

    return (
        <>
            <Head title="Billing" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Billing"
                    description={`Subscription for ${team.name}`}
                />

                {checkoutStatus === 'success' ? (
                    <Alert>
                        <ShieldCheck />
                        <AlertTitle>You're subscribed</AlertTitle>
                        <AlertDescription>
                            Thanks. Stripe is confirming the payment and your
                            shop will unlock in a moment.
                        </AlertDescription>
                    </Alert>
                ) : null}

                {!billing.hasAccess ? (
                    <Alert variant="destructive">
                        <AlertTitle>This shop is locked</AlertTitle>
                        <AlertDescription>
                            {billing.onTrial
                                ? 'Your trial is active.'
                                : 'The trial has ended and there is no active subscription. Subscribe to unlock customers, submissions, cards, and everything else.'}
                        </AlertDescription>
                    </Alert>
                ) : null}

                <Card className="max-w-xl">
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardTitle>CardsmithOS</CardTitle>
                            <Badge
                                variant={
                                    billing.hasAccess
                                        ? 'default'
                                        : 'destructive'
                                }
                            >
                                {label}
                            </Badge>
                        </div>
                        <CardDescription>
                            $29 USD / month. Unlimited customers, submissions,
                            cards, invoices, and expenses for this shop.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <dl className="grid gap-2 text-sm">
                            {billing.onTrial && billing.trialEndsAt ? (
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Trial ends
                                    </dt>
                                    <dd>{formatDate(billing.trialEndsAt)}</dd>
                                </div>
                            ) : null}
                            {billing.onGracePeriod && billing.endsAt ? (
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Access ends
                                    </dt>
                                    <dd>{formatDate(billing.endsAt)}</dd>
                                </div>
                            ) : null}
                            {billing.cardLastFour ? (
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">
                                        Payment method
                                    </dt>
                                    <dd className="flex items-center gap-2">
                                        <CreditCard className="size-4" />
                                        {billing.cardBrand} ••••{' '}
                                        {billing.cardLastFour}
                                    </dd>
                                </div>
                            ) : null}
                        </dl>

                        {canManageBilling ? (
                            <div className="flex flex-wrap gap-2">
                                {!billing.subscribed ? (
                                    <Form {...checkout.form(team.slug)}>
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                disabled={processing}
                                                data-test="billing-subscribe"
                                            >
                                                Subscribe
                                            </Button>
                                        )}
                                    </Form>
                                ) : null}
                                {billing.subscribed || billing.cardLastFour ? (
                                    <Form {...portal.form(team.slug)}>
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                variant="outline"
                                                disabled={processing}
                                                data-test="billing-portal"
                                            >
                                                Manage billing
                                            </Button>
                                        )}
                                    </Form>
                                ) : null}
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">
                                Only the shop owner can manage billing.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

BillingShow.layout = (props: Props) => ({
    breadcrumbs: [{ title: 'Billing', href: show(props.team.slug) }],
});
