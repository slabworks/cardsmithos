import { Form, Head, Link } from '@inertiajs/react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import CustomerFormFields from '@/components/customer-form';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { destroy, edit, index, show, update } from '@/routes/customers';
import type { Customer, Option } from '@/types';

type Props = {
    customer: Customer;
    platforms: Option[];
    referralSources: Option[];
};

export default function CustomersEdit({
    customer,
    platforms,
    referralSources,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title={`Edit ${customer.name}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading title={customer.name} description="Edit customer" />

                <Form
                    {...update.form([slug, customer.id])}
                    className="max-w-2xl space-y-8"
                >
                    {({ errors, processing }) => (
                        <>
                            <CustomerFormFields
                                customer={customer}
                                platforms={platforms}
                                referralSources={referralSources}
                                errors={errors}
                            />
                            <div className="flex items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    Save changes
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href={show([slug, customer.id])}>
                                        Cancel
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="max-w-2xl border-t pt-6">
                    <ConfirmDeleteDialog
                        form={destroy.form([slug, customer.id])}
                        title={`Delete ${customer.name}?`}
                        description="Their submissions, cards, payments, and shipments will be deleted too. This cannot be undone."
                    >
                        <Button type="button" variant="destructive">
                            Delete customer
                        </Button>
                    </ConfirmDeleteDialog>
                </div>
            </div>
        </>
    );
}

CustomersEdit.layout = (props: {
    currentTeam: { slug: string };
    customer: Customer;
}) => ({
    breadcrumbs: [
        { title: 'Customers', href: index(props.currentTeam.slug) },
        {
            title: props.customer.name,
            href: show([props.currentTeam.slug, props.customer.id]),
        },
        {
            title: 'Edit',
            href: edit([props.currentTeam.slug, props.customer.id]),
        },
    ],
});
