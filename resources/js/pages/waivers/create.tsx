import { Form, Head, Link } from '@inertiajs/react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { create, index, store } from '@/routes/waivers';
import type { CustomerOption } from '@/types';

type Props = {
    customers: CustomerOption[];
    selectedCustomerId: number | null;
};

export default function WaiversCreate({
    customers,
    selectedCustomerId,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="New waiver" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="New waiver"
                    description="Create a signing link now. You can assign a customer later if they come through."
                />

                <Form {...store.form(slug)} className="max-w-xl space-y-6">
                    {({ errors, processing }) => (
                        <>
                            <FormField
                                id="customer_id"
                                label="Customer"
                                error={errors.customer_id}
                                hint="Optional. Leave unassigned if you do not have them in the shop yet."
                            >
                                <NativeSelect
                                    id="customer_id"
                                    name="customer_id"
                                    defaultValue={
                                        selectedCustomerId
                                            ? String(selectedCustomerId)
                                            : ''
                                    }
                                >
                                    <option value="">Unassigned</option>
                                    {customers.map((customer) => (
                                        <option
                                            key={customer.id}
                                            value={customer.id}
                                        >
                                            {customer.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>

                            <div className="flex items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    Create waiver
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

WaiversCreate.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Waivers', href: index(props.currentTeam.slug) },
        { title: 'New', href: create(props.currentTeam.slug) },
    ],
});
