import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    ChevronRight,
    FileSignature,
    Search,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { useDebouncedVisit } from '@/hooks/use-debounced-visit';
import { create as createCustomer } from '@/routes/customers';
import { index as estimates } from '@/routes/estimates';
import { create, index, store } from '@/routes/submissions';
import type { CustomerOption } from '@/types';

type IntakeCustomer = CustomerOption & { email: string | null };
type Props = {
    waivers: { id: number; signedDate: string; cardCount: number }[];
    selectedWaiverId: number | null;
    customers: IntakeCustomer[];
    selectedCustomer: IntakeCustomer | null;
    search: string;
};

export default function SubmissionsCreate({
    customers,
    selectedCustomer: selected,
    waivers,
    selectedWaiverId,
    search,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [term, setTerm] = useState(search);
    const [notes, setNotes] = useState('');
    const { schedule, flush } = useDebouncedVisit();
    function selectCustomer(customer?: IntakeCustomer) {
        flush(
            create.url(slug, {
                query: { customer: customer?.id, search: term || undefined },
            }),
        );
    }
    const step = selected ? 2 : 1;

    return (
        <>
            <Head title="New submission" />
            <div className="mx-auto w-full max-w-3xl space-y-6 p-4 md:p-8">
                <header className="space-y-2">
                    <h1 className="text-3xl font-semibold tracking-tight">
                        New submission
                    </h1>
                    <p className="text-muted-foreground text-sm">
                        Already have an approved estimate?{' '}
                        <Link
                            href={estimates(slug, {
                                query: { view: 'intake' },
                            })}
                            className="text-foreground underline underline-offset-4"
                        >
                            Find the estimate
                        </Link>{' '}
                        to start with the agreed cards and fees.
                    </p>
                </header>
                <div className="bg-card overflow-hidden rounded-xl border shadow-sm">
                    <ol className="bg-muted/40 flex items-center gap-3 border-b px-5 py-3 text-sm">
                        <li aria-current={step === 1 ? 'step' : undefined}>
                            <button
                                type="button"
                                onClick={() => selectCustomer()}
                                className="font-medium"
                            >
                                Customer
                            </button>
                        </li>
                        <li
                            aria-current={step === 2 ? 'step' : undefined}
                            className="flex items-center gap-3"
                        >
                            <ChevronRight
                                className="text-muted-foreground size-4"
                                aria-hidden="true"
                            />
                            <span
                                className={
                                    step === 2
                                        ? 'font-medium'
                                        : 'text-muted-foreground'
                                }
                            >
                                Review intake
                            </span>
                        </li>
                    </ol>
                    {!selected ? (
                        <section className="space-y-4 p-5 md:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-lg font-semibold">
                                    Who sent the cards?
                                </h2>
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={createCustomer(slug, {
                                            query: { next: 'submission' },
                                        })}
                                    >
                                        <UserPlus /> New customer
                                    </Link>
                                </Button>
                            </div>
                            <div className="relative">
                                <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                                <Input
                                    type="search"
                                    name="search"
                                    aria-label="Find a customer"
                                    placeholder="Search name, email, or handle"
                                    maxLength={255}
                                    value={term}
                                    className="pl-9"
                                    onChange={(event) => {
                                        const next = event.target.value;
                                        setTerm(next);
                                        schedule(
                                            create.url(slug, {
                                                query: {
                                                    search: next || undefined,
                                                },
                                            }),
                                        );
                                    }}
                                />
                            </div>
                            {term.trim() !== search ? (
                                <p
                                    role="status"
                                    className="text-muted-foreground py-4 text-sm"
                                >
                                    Searching customers…
                                </p>
                            ) : customers.length ? (
                                <ul className="divide-y rounded-lg border">
                                    {customers.map((customer) => (
                                        <li key={customer.id}>
                                            <button
                                                type="button"
                                                className="hover:bg-muted/50 flex w-full items-center justify-between gap-3 p-3 text-left"
                                                onClick={() =>
                                                    selectCustomer(customer)
                                                }
                                            >
                                                <span className="min-w-0">
                                                    <span className="block font-medium">
                                                        {customer.name}
                                                    </span>
                                                    <span className="text-muted-foreground block truncate text-sm">
                                                        {customer.email ||
                                                            `Customer #${customer.id}`}
                                                    </span>
                                                </span>
                                                <ChevronRight className="text-muted-foreground size-4 shrink-0" />
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p
                                    role="status"
                                    className="text-muted-foreground py-4 text-sm"
                                >
                                    No matching customers. Search again or add a
                                    new customer.
                                </p>
                            )}
                        </section>
                    ) : (
                        <Form
                            {...store.form(slug)}
                            className="space-y-5 p-5 md:p-6"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="customer_id"
                                        value={selected.id}
                                    />
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <h2 className="text-xl font-semibold">
                                                {selected.name}
                                            </h2>
                                            <p className="text-muted-foreground text-sm">
                                                {selected.email}
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => selectCustomer()}
                                        >
                                            Change customer
                                        </Button>
                                    </div>
                                    {errors.customer_id && (
                                        <p
                                            role="alert"
                                            className="text-destructive text-sm"
                                        >
                                            {errors.customer_id}
                                        </p>
                                    )}
                                    <div className="bg-muted/40 flex items-start gap-3 rounded-lg border p-3 text-sm">
                                        {selected.hasSignedWaiver ? (
                                            <CheckCircle2 className="size-5 shrink-0 text-emerald-600" />
                                        ) : (
                                            <FileSignature className="size-5 shrink-0 text-amber-600" />
                                        )}
                                        <div>
                                            <p className="font-medium">
                                                {selected.hasSignedWaiver
                                                    ? 'Signed waiver on file'
                                                    : 'Waiver needed before repair'}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {selected.hasSignedWaiver
                                                    ? 'You can review the cards and add photos after creating the submission.'
                                                    : 'You can record the arrival now and collect the signature from the submission.'}
                                            </p>
                                        </div>
                                    </div>
                                    {waivers.length > 0 && (
                                        <FormField
                                            id="waiver_id"
                                            label="Import cards from waiver"
                                            error={errors.waiver_id}
                                        >
                                            <NativeSelect
                                                key={selected.id}
                                                id="waiver_id"
                                                name="waiver_id"
                                                defaultValue={
                                                    selectedWaiverId ?? ''
                                                }
                                            >
                                                <option value="">
                                                    Start without importing
                                                    cards
                                                </option>
                                                {waivers.map((waiver) => (
                                                    <option
                                                        key={waiver.id}
                                                        value={waiver.id}
                                                    >
                                                        Waiver #{waiver.id} ·{' '}
                                                        {waiver.signedDate} ·{' '}
                                                        {waiver.cardCount}{' '}
                                                        {waiver.cardCount === 1
                                                            ? 'card'
                                                            : 'cards'}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                    )}
                                    <FormField
                                        id="notes"
                                        label="Intake notes (optional)"
                                        error={errors.notes}
                                    >
                                        <Textarea
                                            id="notes"
                                            name="notes"
                                            rows={3}
                                            value={notes}
                                            onChange={(event) =>
                                                setNotes(event.target.value)
                                            }
                                            placeholder="Condition on arrival, packaging, or special requests"
                                        />
                                    </FormField>
                                    <Button type="submit" disabled={processing}>
                                        {processing
                                            ? 'Creating…'
                                            : 'Create submission'}{' '}
                                        <ArrowRight />
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </div>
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
