import { Form, Head, Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { edit as editMailingAddress } from '@/routes/shop/mailing-address';
import { edit as editWaiver } from '@/routes/shop/waiver';
import { edit, update } from '@/routes/shop';
import type { Option, ShopSettings } from '@/types';

type Props = {
    logoUrl: string | null;
    settings: ShopSettings;
    publicUrl: string | null;
    currencies: Option[];
};

export default function ShopEdit({
    settings,
    logoUrl,
    publicUrl,
    currencies,
}: Props) {
    const slug = useCurrentTeamSlug();

    return (
        <>
            <Head title="Shop profile" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex max-w-2xl flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Shop profile"
                        description="Your rates, currency, tax, and how your shop appears in the public directory."
                    />
                    <Button variant="outline" asChild>
                        <Link href={editWaiver(slug)}>Edit Waiver</Link>
                    </Button>
                </div>

                <Form
                    {...update.form(slug)}
                    className="max-w-2xl space-y-10"
                    options={{ preserveScroll: true }}
                >
                    {({ errors, processing, recentlySuccessful }) => (
                        <>
                            <section className="space-y-4">
                                <Heading
                                    variant="small"
                                    title="Business"
                                    description="Shown on invoices and your public profile."
                                />
                                <FormField
                                    id="logo"
                                    label="Shop logo"
                                    error={errors.logo}
                                >
                                    {logoUrl && (
                                        <img
                                            src={logoUrl}
                                            alt="Current shop logo"
                                            className="size-16 object-contain"
                                        />
                                    )}
                                    <Input
                                        type="file"
                                        id="logo"
                                        name="logo"
                                        accept="image/png,image/jpeg"
                                    />
                                    <p className="text-muted-foreground text-sm">
                                        PNG or JPEG, up to 2 MB and 2048 × 2048
                                        pixels.
                                    </p>
                                    {logoUrl && (
                                        <label className="flex items-center gap-2">
                                            <input
                                                type="checkbox"
                                                name="remove_logo"
                                                value="1"
                                            />{' '}
                                            Remove current logo
                                        </label>
                                    )}
                                </FormField>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        id="company_name"
                                        label="Shop name"
                                        error={errors.company_name}
                                    >
                                        <Input
                                            id="company_name"
                                            name="company_name"
                                            defaultValue={
                                                settings.company_name ?? ''
                                            }
                                            placeholder="Slabworks"
                                        />
                                    </FormField>
                                    <FormField
                                        id="store_slug"
                                        label="Public URL"
                                        error={errors.store_slug}
                                        hint="Lowercase letters, numbers, and hyphens."
                                    >
                                        <div className="flex items-center gap-2">
                                            <span className="text-muted-foreground text-sm">
                                                /c/
                                            </span>
                                            <Input
                                                id="store_slug"
                                                name="store_slug"
                                                defaultValue={
                                                    settings.store_slug ?? ''
                                                }
                                                placeholder="slabworks"
                                            />
                                        </div>
                                    </FormField>
                                </div>
                                <FormField
                                    id="bio"
                                    label="Bio"
                                    error={errors.bio}
                                >
                                    <Textarea
                                        id="bio"
                                        name="bio"
                                        rows={4}
                                        defaultValue={settings.bio ?? ''}
                                        placeholder="What you specialize in, turnaround times, anything customers should know."
                                    />
                                </FormField>
                            </section>

                            <Separator />

                            <section className="space-y-4">
                                <Heading
                                    variant="small"
                                    title="Rates and tax"
                                    description="Used to estimate card fees and build invoices. Never shown publicly."
                                />
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <FormField
                                        id="currency"
                                        label="Currency"
                                        error={errors.currency}
                                    >
                                        <NativeSelect
                                            id="currency"
                                            name="currency"
                                            defaultValue={settings.currency}
                                        >
                                            {currencies.map((currency) => (
                                                <option
                                                    key={currency.value}
                                                    value={currency.value}
                                                >
                                                    {currency.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    <FormField
                                        id="hourly_rate"
                                        label="Hourly rate"
                                        error={errors.hourly_rate}
                                    >
                                        <Input
                                            id="hourly_rate"
                                            name="hourly_rate"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            inputMode="decimal"
                                            defaultValue={
                                                settings.hourly_rate ?? ''
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="default_fixed_rate"
                                        label="Flat rate per card"
                                        error={errors.default_fixed_rate}
                                    >
                                        <Input
                                            id="default_fixed_rate"
                                            name="default_fixed_rate"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            inputMode="decimal"
                                            defaultValue={
                                                settings.default_fixed_rate ??
                                                ''
                                            }
                                        />
                                    </FormField>
                                </div>
                                <FormField
                                    id="tax_rate"
                                    label="Tax rate (%)"
                                    error={errors.tax_rate}
                                    className="sm:max-w-xs"
                                >
                                    <Input
                                        id="tax_rate"
                                        name="tax_rate"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        max="100"
                                        inputMode="decimal"
                                        defaultValue={settings.tax_rate ?? ''}
                                    />
                                </FormField>
                            </section>

                            <Separator />

                            <section className="space-y-4">
                                <Heading
                                    variant="small"
                                    title="Contact and location"
                                    description="Shown in the directory when your shop is listed."
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        id="contact_email"
                                        label="Contact email"
                                        error={errors.contact_email}
                                    >
                                        <Input
                                            id="contact_email"
                                            name="contact_email"
                                            type="email"
                                            defaultValue={
                                                settings.contact_email ?? ''
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="contact_phone"
                                        label="Contact phone"
                                        error={errors.contact_phone}
                                    >
                                        <Input
                                            id="contact_phone"
                                            name="contact_phone"
                                            type="tel"
                                            defaultValue={
                                                settings.contact_phone ?? ''
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="instagram_handle"
                                        label="Instagram"
                                        error={errors.instagram_handle}
                                        hint="Without the @."
                                    >
                                        <Input
                                            id="instagram_handle"
                                            name="instagram_handle"
                                            defaultValue={
                                                settings.instagram_handle ?? ''
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        id="tiktok_handle"
                                        label="TikTok"
                                        error={errors.tiktok_handle}
                                        hint="Without the @."
                                    >
                                        <Input
                                            id="tiktok_handle"
                                            name="tiktok_handle"
                                            defaultValue={
                                                settings.tiktok_handle ?? ''
                                            }
                                        />
                                    </FormField>
                                </div>
                                <div className="grid grid-cols-[minmax(0,1fr)_8rem] items-start gap-4">
                                    <FormField
                                        id="location_name"
                                        label="City / region"
                                        error={errors.location_name}
                                    >
                                        <Input
                                            id="location_name"
                                            name="location_name"
                                            defaultValue={
                                                settings.location_name ?? ''
                                            }
                                            placeholder="Toronto, ON"
                                        />
                                    </FormField>
                                    <FormField
                                        id="country"
                                        label="Country"
                                        error={errors.country}
                                    >
                                        <Input
                                            id="country"
                                            name="country"
                                            maxLength={2}
                                            className="uppercase"
                                            defaultValue={
                                                settings.country ?? ''
                                            }
                                            placeholder="CA"
                                        />
                                    </FormField>
                                </div>
                                <div className="space-y-2">
                                    <Label>Mailing address</Label>
                                    <p className="text-muted-foreground text-sm">
                                        For incoming packages. Kept private and
                                        never shown publicly. Changing it
                                        requires your password.
                                    </p>
                                    <p className="text-sm whitespace-pre-wrap">
                                        {settings.mailing_address ??
                                            'No mailing address yet.'}
                                    </p>
                                    <Button variant="outline" asChild>
                                        <Link href={editMailingAddress(slug)}>
                                            Edit mailing address
                                        </Link>
                                    </Button>
                                </div>
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="sends_shipping_instructions_on_sign"
                                        name="sends_shipping_instructions_on_sign"
                                        defaultChecked={
                                            settings.sends_shipping_instructions_on_sign
                                        }
                                        value="1"
                                    />
                                    <div className="grid gap-1">
                                        <Label htmlFor="sends_shipping_instructions_on_sign">
                                            Email shipping instructions when a
                                            waiver is signed
                                        </Label>
                                        <p className="text-muted-foreground text-sm">
                                            The signer gets your mailing address
                                            and a printable package slip. You
                                            can still send those emails from the
                                            waiver.
                                        </p>
                                        {settings.mailing_address ? null : (
                                            <p className="text-muted-foreground text-sm">
                                                Add a mailing address first.
                                                Nothing is sent until one is
                                                saved.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </section>

                            <Separator />

                            <section className="space-y-4">
                                <Heading
                                    variant="small"
                                    title="Public directory"
                                    description="List your shop so collectors can find you. Only your name, bio, location, contact info, and socials are shown."
                                />
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="is_listed_in_directory"
                                        name="is_listed_in_directory"
                                        defaultChecked={
                                            settings.is_listed_in_directory
                                        }
                                        value="1"
                                    />
                                    <div className="grid gap-1">
                                        <Label htmlFor="is_listed_in_directory">
                                            List my shop in the directory
                                        </Label>
                                        {publicUrl ? (
                                            <a
                                                href={publicUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="text-muted-foreground inline-flex items-center gap-1 text-xs underline-offset-4 hover:underline"
                                            >
                                                {publicUrl}
                                                <ExternalLink className="size-3" />
                                            </a>
                                        ) : null}
                                    </div>
                                </div>
                            </section>

                            <div className="flex items-center gap-4">
                                <Button type="submit" disabled={processing}>
                                    Save
                                </Button>
                                {recentlySuccessful ? (
                                    <span className="text-muted-foreground text-sm">
                                        Saved.
                                    </span>
                                ) : null}
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ShopEdit.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [
        { title: 'Shop profile', href: edit(props.currentTeam.slug) },
    ],
});
