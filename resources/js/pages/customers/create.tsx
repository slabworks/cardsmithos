import { Form, Head, Link } from '@inertiajs/react';
import CustomerFormFields from '@/components/customer-form';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { create, index, store } from '@/routes/customers';
import { create as createSubmission } from '@/routes/submissions';
import type { Option } from '@/types';

type Props = {
    forSubmission: boolean;
    platforms: Option[];
    referralSources: Option[];
};

export default function CustomersCreate({
    platforms,
    referralSources,
    forSubmission,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="New customer" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="New customer"
                    description="Contact details and where their cards ship back to."
                />

                <Form {...store.form(slug)} className="max-w-2xl space-y-8">
                    {({ errors, processing }) => (
                        <>
                            {forSubmission && (
                                <input
                                    type="hidden"
                                    name="next"
                                    value="submission"
                                />
                            )}
                            <CustomerFormFields
                                platforms={platforms}
                                referralSources={referralSources}
                                errors={errors}
                            />
                            <div className="flex items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    {forSubmission
                                        ? 'Save and continue intake'
                                        : 'Create customer'}
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link
                                        href={
                                            forSubmission
                                                ? createSubmission(slug)
                                                : index(slug)
                                        }
                                    >
                                        Cancel
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CustomersCreate.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Customers', href: index(props.currentTeam.slug) },
        { title: 'New', href: create(props.currentTeam.slug) },
    ],
});
