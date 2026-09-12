import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { create as createCustomer } from '@/routes/customers';
import { create, index, store } from '@/routes/submissions';
import { create as createWaiver } from '@/routes/waivers';
import type { CustomerOption } from '@/types';

type Props = {
    customers: CustomerOption[];
    selectedCustomerId: number | null;
};

export default function SubmissionsCreate({
    customers,
    selectedCustomerId,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [customerId, setCustomerId] = useState(
        selectedCustomerId ? String(selectedCustomerId) : '',
    );
    const selectedCustomer = customers.find(
        (customer) => String(customer.id) === customerId,
    );
    const missingWaiver =
        selectedCustomer !== undefined && !selectedCustomer.hasSignedWaiver;

    return (
        <>
            <Head title="New submission" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="New submission"
                    description="Create a batch when their cards arrive. Work can start once they have a signed waiver on file."
                />

                {missingWaiver ? (
                    <Alert className="max-w-xl">
                        <AlertTitle>No signed waiver on file</AlertTitle>
                        <AlertDescription>
                            You can still intake this batch.{' '}
                            <Link
                                href={createWaiver(slug, {
                                    query: { customer: selectedCustomer.id },
                                })}
                                className="underline underline-offset-4"
                            >
                                Issue a waiver
                            </Link>{' '}
                            before work starts.
                        </AlertDescription>
                    </Alert>
                ) : null}

                <Form {...store.form(slug)} className="max-w-xl space-y-6">
                    {({ errors, processing }) => (
                        <>
                            <FormField
                                id="customer_id"
                                label="Customer"
                                error={errors.customer_id}
                            >
                                {customers.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">
                                        You need a customer first.{' '}
                                        <Link
                                            href={createCustomer(slug)}
                                            className="underline underline-offset-4"
                                        >
                                            Add one
                                        </Link>
                                        .
                                    </p>
                                ) : (
                                    <NativeSelect
                                        id="customer_id"
                                        name="customer_id"
                                        required
                                        value={customerId}
                                        onChange={(event) =>
                                            setCustomerId(event.target.value)
                                        }
                                    >
                                        <option value="" disabled>
                                            Choose a customer
                                        </option>
                                        {customers.map((customer) => (
                                            <option
                                                key={customer.id}
                                                value={customer.id}
                                            >
                                                {customer.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                )}
                            </FormField>

                            <FormField
                                id="notes"
                                label="Notes"
                                error={errors.notes}
                                hint="Internal notes about this batch."
                            >
                                <Textarea id="notes" name="notes" rows={4} />
                            </FormField>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="submit"
                                    disabled={
                                        processing || customers.length === 0
                                    }
                                >
                                    Create submission
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href={index(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

SubmissionsCreate.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
        { title: 'New', href: create(props.currentTeam.slug) },
    ],
});
