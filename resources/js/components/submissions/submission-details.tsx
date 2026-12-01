import { Form, Link, router } from '@inertiajs/react';
import { ArrowRight, Copy } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { show as showEstimate } from '@/routes/estimates';
import { update } from '@/routes/submissions';
import { store as issueWaiver } from '@/routes/submissions/waiver';
import { show as showWaiver } from '@/routes/waivers';
import type { SubmissionWorkspaceProps } from '@/types';

type Props = Pick<
    SubmissionWorkspaceProps,
    'submission' | 'customer' | 'waiver' | 'customers' | 'sourceEstimateId'
>;

export default function SubmissionDetails({
    submission,
    customer,
    waiver,
    customers,
    sourceEstimateId,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;
    const signingUrl = waiver?.signingUrl;
    const [loadingCustomers, setLoadingCustomers] = useState(false);

    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <div className="flex flex-col gap-6">
                <CardPanel>
                    <CardHeader>
                        <CardTitle>Service waiver</CardTitle>
                        <CardDescription>
                            {waiverSigned && waiver
                                ? `Covered by waiver signed ${formatDate(waiver.signedAt)} by ${waiver.signerName}`
                                : waiver?.isExpired
                                  ? 'The signing link has expired. Open the waiver to renew it.'
                                  : waiver
                                    ? 'Waiting for the customer to sign. Share the signing link with the customer.'
                                    : 'Issue a waiver before starting repair work.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-2">
                        {signingUrl && (
                            <Button
                                size="sm"
                                onClick={async () => {
                                    try {
                                        await navigator.clipboard.writeText(
                                            signingUrl,
                                        );
                                        toast.success(
                                            'Waiver signing link copied.',
                                        );
                                    } catch {
                                        toast.error(
                                            'Could not copy the signing link.',
                                        );
                                    }
                                }}
                            >
                                <Copy /> Copy signing link
                            </Button>
                        )}
                        {waiver ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={showWaiver([slug, waiver.id], {
                                        query: { submission: submission.id },
                                    })}
                                >
                                    {waiverSigned
                                        ? 'View signed waiver'
                                        : 'Open waiver'}
                                </Link>
                            </Button>
                        ) : (
                            <Form
                                {...issueWaiver.form(ids)}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button size="sm" disabled={processing}>
                                        Issue waiver
                                    </Button>
                                )}
                            </Form>
                        )}
                    </CardContent>
                </CardPanel>
                {sourceEstimateId && (
                    <Button asChild variant="outline">
                        <Link href={showEstimate([slug, sourceEstimateId])}>
                            View source estimate #{sourceEstimateId}{' '}
                            <ArrowRight />
                        </Link>
                    </Button>
                )}
            </div>
            <CardPanel className="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Customer and intake notes</CardTitle>
                </CardHeader>
                <CardContent>
                    <Form
                        {...update.form(ids)}
                        className="grid gap-4 sm:grid-cols-2"
                        options={{ preserveScroll: true }}
                    >
                        {({ errors, processing, recentlySuccessful }) => (
                            <>
                                <FormField
                                    id="customer_id"
                                    label="Customer"
                                    error={errors.customer_id}
                                >
                                    {sourceEstimateId === null && customers ? (
                                        <NativeSelect
                                            id="customer_id"
                                            name="customer_id"
                                            defaultValue={String(customer.id)}
                                        >
                                            {customers.map((option) => (
                                                <option
                                                    key={option.id}
                                                    value={option.id}
                                                >
                                                    {option.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    ) : (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Input
                                                id="customer_id"
                                                className="min-w-32 flex-1"
                                                value={customer.name}
                                                readOnly
                                            />
                                            {sourceEstimateId === null && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={loadingCustomers}
                                                    onClick={() => {
                                                        setLoadingCustomers(
                                                            true,
                                                        );
                                                        router.reload({
                                                            only: ['customers'],
                                                            onFinish: () =>
                                                                setLoadingCustomers(
                                                                    false,
                                                                ),
                                                        });
                                                    }}
                                                >
                                                    {loadingCustomers
                                                        ? 'Loading…'
                                                        : 'Change customer'}
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </FormField>
                                <FormField
                                    id="notes"
                                    label="Notes"
                                    error={errors.notes}
                                    className="sm:col-span-2"
                                >
                                    <Textarea
                                        id="notes"
                                        name="notes"
                                        rows={3}
                                        defaultValue={submission.notes ?? ''}
                                    />
                                </FormField>
                                <div className="flex items-center gap-3 sm:col-span-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={processing}
                                    >
                                        Save intake details
                                    </Button>
                                    {recentlySuccessful ? (
                                        <span className="text-muted-foreground text-sm">
                                            Saved.
                                        </span>
                                    ) : null}
                                </div>
                            </>
                        )}
                    </Form>
                </CardContent>
            </CardPanel>
        </div>
    );
}
