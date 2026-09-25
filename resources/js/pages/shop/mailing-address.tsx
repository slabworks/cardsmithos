import { Form, Head, Link } from '@inertiajs/react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { edit as editShop } from '@/routes/shop';
import { edit, update } from '@/routes/shop/mailing-address';

type Props = {
    mailingAddress: string | null;
};

export default function MailingAddress({ mailingAddress }: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Mailing address" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Mailing address"
                    description="Where customers should send packages. This stays private."
                />

                <Form
                    {...update.form(slug)}
                    className="max-w-2xl space-y-6"
                    options={{ preserveScroll: true }}
                >
                    {({ errors, processing }) => (
                        <>
                            <FormField
                                id="mailing_address"
                                label="Mailing address"
                                error={errors.mailing_address}
                            >
                                <Textarea
                                    id="mailing_address"
                                    name="mailing_address"
                                    rows={4}
                                    defaultValue={mailingAddress ?? ''}
                                    placeholder={
                                        '123 Repair Lane\nToronto, ON M5V 1A1\nCanada'
                                    }
                                />
                            </FormField>

                            <div className="flex items-center gap-4">
                                <Button type="submit" disabled={processing}>
                                    Save
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={editShop(slug)}>Cancel</Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

MailingAddress.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        {
            title: 'Shop profile',
            href: editShop(props.currentTeam.slug),
        },
        {
            title: 'Mailing address',
            href: edit(props.currentTeam.slug),
        },
    ],
});
