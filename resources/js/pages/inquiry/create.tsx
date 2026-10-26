import { Form, Head, Link } from '@inertiajs/react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WaiverCardRoster from '@/components/waiver-card-roster';
import { show } from '@/routes/directory';
import { search, store } from '@/routes/inquiry';
import type { Option } from '@/types';

type Props = {
    shop: { name: string; slug: string };
    contact: {
        name: string;
        email: string;
        instagram_handle: string | null;
    } | null;
    tcgs: Option[];
    catalogGames: string[];
};

export default function CreateInquiry({
    shop,
    contact,
    tcgs,
    catalogGames,
}: Props) {
    return (
        <>
            <Head title={`Inquiry · ${shop.name}`} />
            <div className="mx-auto w-full max-w-2xl space-y-6">
                <Link href={show(shop.slug)} className="text-sm underline">
                    Back to {shop.name}
                </Link>
                <Heading
                    title={`Ask ${shop.name} about your cards`}
                    description="Share your cards and their damage so the shop can review them. No account needed."
                />
                <Form {...store.form(shop.slug)} className="space-y-6">
                    {({ errors, processing, progress }) => (
                        <>
                            <fieldset
                                disabled={processing}
                                className="space-y-4"
                            >
                                <FormField
                                    id="name"
                                    label="Name"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        autoComplete="name"
                                        required
                                        maxLength={255}
                                        defaultValue={contact?.name}
                                    />
                                </FormField>
                                <FormField
                                    id="email"
                                    label="Email"
                                    error={errors.email}
                                    hint="Use the same email when signing your waiver so the shop can connect your records."
                                >
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        autoComplete="email"
                                        required
                                        maxLength={255}
                                        defaultValue={contact?.email}
                                    />
                                </FormField>
                                <FormField
                                    id="instagram"
                                    label="Instagram handle (optional)"
                                    error={errors.instagram_handle}
                                >
                                    <Input
                                        id="instagram"
                                        name="instagram_handle"
                                        maxLength={30}
                                        placeholder="@yourhandle"
                                        defaultValue={
                                            contact?.instagram_handle ?? ''
                                        }
                                    />
                                </FormField>
                            </fieldset>
                            <WaiverCardRoster
                                searchUrl={search.url(shop.slug)}
                                tcgs={tcgs}
                                catalogGames={catalogGames}
                                errors={errors}
                                disabled={processing}
                                damagePhotos
                            />
                            {progress ? (
                                <p role="status">
                                    Uploading photos: {progress.percentage}%
                                </p>
                            ) : null}
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Sending…' : 'Send inquiry'}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
