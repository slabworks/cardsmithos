import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import WaiverSearch, {
    type WaiverOption,
} from '@/components/estimates/waiver-search';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { create, index, store } from '@/routes/estimates';

type Props = {
    selectedWaiver: WaiverOption | null;
};

export default function EstimatesCreate({ selectedWaiver }: Props) {
    const slug = useCurrentTeamSlug();
    const [useWaiver, setUseWaiver] = useState(selectedWaiver !== null);
    const [waiver, setWaiver] = useState<WaiverOption | null>(selectedWaiver);
    const [importCards, setImportCards] = useState(true);

    return (
        <>
            <Head title="New estimate" />
            <div className="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="New estimate"
                    description="Start a draft for your customer, then add cards and prices. You can request a waiver after approval."
                />
                <Form {...store.form(slug)} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="use-waiver"
                                    checked={useWaiver}
                                    onCheckedChange={(value) =>
                                        setUseWaiver(value === true)
                                    }
                                />
                                <Label htmlFor="use-waiver">
                                    Use an existing signed waiver
                                </Label>
                            </div>
                            <fieldset
                                hidden={useWaiver}
                                disabled={useWaiver}
                                className="space-y-4"
                            >
                                <legend className="sr-only">
                                    Estimate recipient
                                </legend>
                                <FormField
                                    id="customer_name"
                                    label="Customer name or handle"
                                    error={errors.customer_name}
                                >
                                    <Input
                                        id="customer_name"
                                        name="customer_name"
                                        required
                                        maxLength={255}
                                        autoComplete="off"
                                    />
                                </FormField>
                                <FormField
                                    id="customer_email"
                                    label="Customer email (optional)"
                                    error={errors.customer_email}
                                    hint="Enter an address to email the estimate. If you share a link by DM, the customer must enter their email to respond."
                                >
                                    <Input
                                        id="customer_email"
                                        name="customer_email"
                                        type="email"
                                        maxLength={255}
                                        autoComplete="off"
                                    />
                                </FormField>
                            </fieldset>
                            {useWaiver && (
                                <div className="space-y-4">
                                    <input
                                        type="hidden"
                                        name="service_waiver_id"
                                        value={waiver?.id ?? ''}
                                    />
                                    <FormField
                                        id="waiver"
                                        label="Signed waiver"
                                        error={errors.service_waiver_id}
                                    >
                                        <WaiverSearch
                                            selected={waiver}
                                            onSelect={setWaiver}
                                        />
                                    </FormField>
                                    {waiver && (
                                        <p className="text-muted-foreground text-sm">
                                            Signed {formatDate(waiver.signedAt)}
                                            . Send the estimate to{' '}
                                            {waiver.signerEmail}.
                                        </p>
                                    )}
                                    {waiver && waiver.cardCount > 0 && (
                                        <div className="flex items-center gap-3">
                                            <input
                                                type="hidden"
                                                name="import_cards"
                                                value={importCards ? '1' : '0'}
                                            />
                                            <Checkbox
                                                id="import-cards"
                                                checked={importCards}
                                                onCheckedChange={(value) =>
                                                    setImportCards(
                                                        value === true,
                                                    )
                                                }
                                            />
                                            <Label htmlFor="import-cards">
                                                Add cards from this waiver (
                                                {waiver.cardCount})
                                            </Label>
                                        </div>
                                    )}
                                </div>
                            )}
                            <InputError message={errors.estimate} />
                            <Button
                                type="submit"
                                disabled={
                                    processing || (useWaiver && waiver === null)
                                }
                            >
                                Create estimate
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

EstimatesCreate.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Estimates', href: index(props.currentTeam.slug) },
        { title: 'New estimate', href: create(props.currentTeam.slug) },
    ],
});
