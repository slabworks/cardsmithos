import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import WaiverSearch, {
    type WaiverOption,
} from '@/components/estimates/waiver-search';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { create, index, store } from '@/routes/estimates';
import { index as waiversIndex } from '@/routes/waivers';

type Props = {
    selectedWaiver: WaiverOption | null;
};

export default function EstimatesCreate({ selectedWaiver }: Props) {
    const slug = useCurrentTeamSlug();
    const [waiver, setWaiver] = useState<WaiverOption | null>(selectedWaiver);
    const [importCards, setImportCards] = useState(true);

    return (
        <>
            <Head title="New estimate" />
            <div className="mx-auto flex w-full max-w-2xl flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="New estimate"
                    description="The estimate is emailed to the address the customer used when they signed the waiver."
                />
                <Form {...store.form(slug)} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="service_waiver_id"
                                value={waiver?.id ?? ''}
                            />
                            <input
                                type="hidden"
                                name="import_cards"
                                value={importCards ? '1' : '0'}
                            />
                            <FormField
                                id="waiver"
                                label="Signed waiver"
                                error={errors.service_waiver_id}
                                hint="Search by the name or email on the signed waiver."
                            >
                                <WaiverSearch
                                    selected={waiver}
                                    onSelect={setWaiver}
                                />
                            </FormField>
                            {waiver ? (
                                <p className="text-muted-foreground text-sm">
                                    Signed {formatDate(waiver.signedAt)}. The
                                    estimate will be sent to{' '}
                                    {waiver.signerEmail}.
                                </p>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    No waiver selected.{' '}
                                    <Link
                                        href={waiversIndex(slug)}
                                        className="underline"
                                    >
                                        Waivers
                                    </Link>{' '}
                                    lists everyone who still needs to sign.
                                </p>
                            )}
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="import-cards"
                                    checked={importCards}
                                    onCheckedChange={(value) =>
                                        setImportCards(value === true)
                                    }
                                    disabled={waiver === null}
                                />
                                <Label
                                    htmlFor="import-cards"
                                    className="font-normal"
                                >
                                    Add the cards this customer listed on the
                                    waiver
                                    {waiver ? ` (${waiver.cardCount})` : ''}
                                </Label>
                            </div>
                            <InputError message={errors.estimate} />
                            <Button disabled={processing || waiver === null}>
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
