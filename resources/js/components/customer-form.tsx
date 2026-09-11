import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import type { Customer, Option } from '@/types';

type Props = {
    customer?: Customer | null;
    platforms: Option[];
    referralSources: Option[];
    errors: Record<string, string>;
};

/**
 * Field set shared by the create and edit pages. Lives inside an Inertia <Form>.
 */
export default function CustomerFormFields({
    customer,
    platforms,
    referralSources,
    errors,
}: Props) {
    return (
        <div className="space-y-8">
            <section className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        id="name"
                        label="Name"
                        error={errors.name}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="name"
                            name="name"
                            required
                            autoFocus
                            defaultValue={customer?.name ?? ''}
                        />
                    </FormField>
                    <FormField id="email" label="Email" error={errors.email}>
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            defaultValue={customer?.email ?? ''}
                        />
                    </FormField>
                    <FormField id="phone" label="Phone" error={errors.phone}>
                        <Input
                            id="phone"
                            name="phone"
                            type="tel"
                            defaultValue={customer?.phone ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="platform"
                        label="Where you talk"
                        error={errors.platform}
                    >
                        <NativeSelect
                            id="platform"
                            name="platform"
                            defaultValue={customer?.platform ?? ''}
                        >
                            <option value="">—</option>
                            {platforms.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField id="handle" label="Handle" error={errors.handle}>
                        <Input
                            id="handle"
                            name="handle"
                            placeholder="@collector"
                            defaultValue={customer?.handle ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="referral_source"
                        label="How they found you"
                        error={errors.referral_source}
                        className="sm:col-span-2"
                    >
                        <NativeSelect
                            id="referral_source"
                            name="referral_source"
                            defaultValue={customer?.referral_source ?? ''}
                        >
                            <option value="">—</option>
                            {referralSources.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                </div>
            </section>

            <Separator />

            <section className="space-y-4">
                <Heading
                    variant="small"
                    title="Shipping address"
                    description="Used as the default address on shipments."
                />
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        id="address_line"
                        label="Street"
                        error={errors.address_line}
                        className="sm:col-span-2"
                    >
                        <Input
                            id="address_line"
                            name="address_line"
                            defaultValue={customer?.address_line ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="address_city"
                        label="City"
                        error={errors.address_city}
                    >
                        <Input
                            id="address_city"
                            name="address_city"
                            defaultValue={customer?.address_city ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="address_region"
                        label="Province / state"
                        error={errors.address_region}
                    >
                        <Input
                            id="address_region"
                            name="address_region"
                            defaultValue={customer?.address_region ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="address_postal_code"
                        label="Postal code"
                        error={errors.address_postal_code}
                    >
                        <Input
                            id="address_postal_code"
                            name="address_postal_code"
                            defaultValue={customer?.address_postal_code ?? ''}
                        />
                    </FormField>
                    <FormField
                        id="address_country"
                        label="Country code"
                        error={errors.address_country}
                        hint="Two letters, e.g. CA."
                    >
                        <Input
                            id="address_country"
                            name="address_country"
                            maxLength={2}
                            className="uppercase"
                            defaultValue={customer?.address_country ?? ''}
                        />
                    </FormField>
                </div>
            </section>

            <Separator />

            <FormField id="notes" label="Notes" error={errors.notes}>
                <Textarea
                    id="notes"
                    name="notes"
                    rows={3}
                    defaultValue={customer?.notes ?? ''}
                />
            </FormField>
        </div>
    );
}
