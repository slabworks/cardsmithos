import { Form, Head, Link } from '@inertiajs/react';
import ExpenseFormFields from '@/components/expense-form';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { create, index, store } from '@/routes/expenses';
import type { Option } from '@/types';

type Props = {
    categories: Option[];
};

export default function ExpensesCreate({ categories }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Record expense" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading title="Record expense" />

                <Form {...store.form(slug)} className="max-w-xl space-y-6">
                    {({ errors, processing }) => (
                        <>
                            <ExpenseFormFields
                                categories={categories}
                                errors={errors}
                            />
                            <div className="flex items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    Save expense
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

ExpensesCreate.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Expenses', href: index(props.currentTeam.slug) },
        { title: 'New', href: create(props.currentTeam.slug) },
    ],
});
