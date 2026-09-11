import { Form, Head, Link } from '@inertiajs/react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import ExpenseFormFields from '@/components/expense-form';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { destroy, edit, index, update } from '@/routes/expenses';
import type { Expense, Option } from '@/types';

type Props = {
    expense: Expense;
    categories: Option[];
};

export default function ExpensesEdit({ expense, categories }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Edit expense" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading title="Edit expense" />

                <Form
                    {...update.form([slug, expense.id])}
                    className="max-w-xl space-y-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <ExpenseFormFields
                                expense={expense}
                                categories={categories}
                                errors={errors}
                            />
                            <div className="flex items-center gap-2">
                                <Button type="submit" disabled={processing}>
                                    Save changes
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href={index(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="max-w-xl border-t pt-6">
                    <ConfirmDeleteDialog
                        form={destroy.form([slug, expense.id])}
                        title="Delete expense?"
                        description={`"${expense.description}" will be removed.`}
                    >
                        <Button type="button" variant="destructive">
                            Delete
                        </Button>
                    </ConfirmDeleteDialog>
                </div>
            </div>
        </>
    );
}

ExpensesEdit.layout = (props: {
    currentTeam: { slug: string };
    expense: Expense;
}) => ({
    breadcrumbs: [
        { title: 'Expenses', href: index(props.currentTeam.slug) },
        {
            title: 'Edit',
            href: edit([props.currentTeam.slug, props.expense.id]),
        },
    ],
});
