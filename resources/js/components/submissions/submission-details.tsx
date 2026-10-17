import { Form, Link } from '@inertiajs/react';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { update } from '@/routes/submissions';
import { create as createWaiver, show as showWaiver } from '@/routes/waivers';
import type { SubmissionWorkspaceProps } from '@/types';

type Props = Pick<
    SubmissionWorkspaceProps,
    'submission' | 'customer' | 'waiver' | 'customers' | 'submissionStatuses'
>;

export default function SubmissionDetails({
    submission,
    customer,
    waiver,
    customers = [],
    submissionStatuses,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const waiverSigned = submission.waiverSigned;

    return (
        <div className="grid gap-6 lg:grid-cols-3">
            <CardPanel className="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Details</CardTitle>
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
                                    id="status"
                                    label="Status"
                                    error={errors.status}
                                >
                                    <NativeSelect
                                        id="status"
                                        name="status"
                                        defaultValue={submission.status}
                                    >
                                        {submissionStatuses.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                                disabled={
                                                    !waiverSigned &&
                                                    [
                                                        'in_progress',
                                                        'complete',
                                                    ].includes(option.value)
                                                }
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField
                                    id="customer_id"
                                    label="Customer"
                                    error={errors.customer_id}
                                >
                                    <NativeSelect
                                        id="customer_id"
                                        name="customer_id"
                                        defaultValue={String(customer.id)}
                                        disabled={customers.length === 0}
                                        className={
                                            customers.length === 0
                                                ? 'animate-pulse'
                                                : undefined
                                        }
                                    >
                                        {customers.length === 0 ? (
                                            <option value={customer.id}>
                                                {customer.name}
                                            </option>
                                        ) : (
                                            customers.map((option) => (
                                                <option
                                                    key={option.id}
                                                    value={option.id}
                                                >
                                                    {option.name}
                                                </option>
                                            ))
                                        )}
                                    </NativeSelect>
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
                                        Save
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

            <div className="flex flex-col gap-6">
                <CardPanel>
                    <CardHeader>
                        <CardTitle>Service waiver</CardTitle>
                        <CardDescription>
                            {waiverSigned && waiver
                                ? `Covered by waiver signed ${formatDate(waiver.signedAt)} by ${waiver.signerName}`
                                : 'Customer has no signed waiver.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {waiverSigned && waiver ? (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={showWaiver([slug, waiver.id])}>
                                    View waiver
                                </Link>
                            </Button>
                        ) : (
                            <Button variant="outline" size="sm" asChild>
                                <Link
                                    href={createWaiver(slug, {
                                        query: {
                                            customer: customer.id,
                                        },
                                    })}
                                >
                                    Issue waiver
                                </Link>
                            </Button>
                        )}
                    </CardContent>
                </CardPanel>
            </div>
        </div>
    );
}
