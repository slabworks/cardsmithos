import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { edit as editShop } from '@/routes/shop';
import { edit, update } from '@/routes/shop/waiver';

type Props = {
    agreementText: string;
    defaultAgreementText: string;
};

export default function ShopWaiver({
    agreementText,
    defaultAgreementText,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [draft, setDraft] = useState(agreementText);

    return (
        <>
            <Head title="Edit waiver" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    as="h1"
                    title="Edit waiver"
                    description="Your shop will use this wording for waivers issued after you save."
                />

                <Form
                    {...update.form(slug)}
                    className="max-w-2xl space-y-6"
                    options={{ preserveScroll: true }}
                >
                    {({ errors, processing }) => (
                        <>
                            <FormField
                                id="waiver_agreement_text"
                                label="Waiver text"
                                error={errors.waiver_agreement_text}
                            >
                                <Textarea
                                    id="waiver_agreement_text"
                                    name="waiver_agreement_text"
                                    value={draft}
                                    onChange={(event) =>
                                        setDraft(event.target.value)
                                    }
                                    rows={18}
                                    className="field-sizing-fixed resize-y leading-relaxed"
                                    maxLength={50000}
                                    required
                                    aria-invalid={Boolean(
                                        errors.waiver_agreement_text,
                                    )}
                                />
                            </FormField>

                            <div className="flex flex-wrap items-center gap-3">
                                <Button type="submit" disabled={processing}>
                                    Save waiver
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={editShop(slug)}>Cancel</Link>
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={
                                        processing ||
                                        draft === defaultAgreementText
                                    }
                                    onClick={() =>
                                        setDraft(defaultAgreementText)
                                    }
                                >
                                    Use standard wording
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ShopWaiver.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Shop profile', href: editShop(props.currentTeam.slug) },
        { title: 'Edit waiver', href: edit(props.currentTeam.slug) },
    ],
});
