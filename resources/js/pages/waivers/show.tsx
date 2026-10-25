import { Form, Head, Link } from '@inertiajs/react';
import { Check, Copy, Mail, RefreshCw, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { WaiverCardList } from '@/components/waiver-card-roster';
import type { WaiverCard } from '@/components/waiver-card-roster';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { NativeSelect } from '@/components/ui/native-select';
import { Separator } from '@/components/ui/separator';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { show as showCustomer } from '@/routes/customers';
import { create as createEstimate } from '@/routes/estimates';
import { edit as editShop } from '@/routes/shop';
import {
    createCustomer,
    destroy,
    index,
    renew,
    shippingInstructions,
    show,
    update,
} from '@/routes/waivers';
import type { CustomerOption, Waiver } from '@/types';

type Props = {
    waiver: Waiver;
    cards: WaiverCard[];
    customers: CustomerOption[];
    canEmailShippingInstructions: boolean;
};

function CopyButton({ value }: { value: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={async () => {
                await navigator.clipboard.writeText(value);
                setCopied(true);
                setTimeout(() => setCopied(false), 1500);
            }}
        >
            {copied ? <Check /> : <Copy />}
            {copied ? 'Copied' : 'Copy link'}
        </Button>
    );
}

export default function WaiversShow({
    waiver,
    cards,
    customers,
    canEmailShippingInstructions,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, waiver.id];

    return (
        <>
            <Head title={`Waiver #${waiver.id}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="space-y-2">
                        <Heading
                            title={`Waiver #${waiver.id}`}
                            description={`Created ${formatDate(waiver.createdAt)}`}
                        />
                        <div className="flex flex-wrap items-center gap-2">
                            <StatusBadge color={waiver.statusColor}>
                                {waiver.statusLabel}
                            </StatusBadge>
                            {waiver.isSigned ? (
                                <StatusBadge
                                    color={
                                        waiver.shippingInstructionsSentAt
                                            ? 'sky'
                                            : 'amber'
                                    }
                                >
                                    {waiver.shippingInstructionsSentAt
                                        ? `Instructions emailed ${formatDate(waiver.shippingInstructionsSentAt)}`
                                        : 'Instructions not emailed'}
                                </StatusBadge>
                            ) : null}
                        </div>
                    </div>
                    {!waiver.isSigned ? (
                        <ConfirmDeleteDialog
                            form={destroy.form(ids)}
                            title="Delete this waiver?"
                            description="The signing link will stop working. Signed waivers cannot be deleted."
                        >
                            <Button variant="destructive">
                                <Trash2 /> Delete
                            </Button>
                        </ConfirmDeleteDialog>
                    ) : null}
                </div>

                <CardPanel>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>
                                Expected cards ({cards.length})
                            </CardTitle>
                            <CardDescription>
                                Cards and condition notes supplied by the
                                customer when signing this waiver.
                            </CardDescription>
                        </div>
                        {waiver.isSigned ? (
                            <Button variant="outline" asChild>
                                <Link
                                    href={createEstimate.url(slug, {
                                        query: { waiver: waiver.id },
                                    })}
                                >
                                    Create estimate
                                </Link>
                            </Button>
                        ) : null}
                    </CardHeader>
                    <CardContent>
                        <WaiverCardList cards={cards} />
                    </CardContent>
                </CardPanel>

                <div className="grid gap-6 lg:grid-cols-2">
                    <CardPanel>
                        <CardHeader>
                            <CardTitle>Signing link</CardTitle>
                            <CardDescription>
                                {waiver.isSigned
                                    ? `Signed ${formatDate(waiver.signedAt)} by ${waiver.signerName}`
                                    : waiver.isExpired
                                      ? `Link expired ${formatDate(waiver.expiresAt)}`
                                      : `Link valid until ${formatDate(waiver.expiresAt)}`}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {waiver.signingUrl ? (
                                <div className="space-y-2">
                                    <p className="bg-muted truncate rounded-md px-2 py-1 font-mono text-xs">
                                        {waiver.signingUrl}
                                    </p>
                                    <div className="flex gap-2">
                                        <CopyButton value={waiver.signingUrl} />
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={waiver.signingUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                Preview
                                            </a>
                                        </Button>
                                    </div>
                                </div>
                            ) : null}
                            {waiver.isSigned ? (
                                <>
                                    <dl className="space-y-1 text-sm">
                                        <div className="flex justify-between gap-4">
                                            <dt className="text-muted-foreground">
                                                Signer
                                            </dt>
                                            <dd>{waiver.signerName}</dd>
                                        </div>
                                        <div className="flex justify-between gap-4">
                                            <dt className="text-muted-foreground">
                                                Email
                                            </dt>
                                            <dd>{waiver.signerEmail ?? '—'}</dd>
                                        </div>
                                        {waiver.packageCode ? (
                                            <div className="flex justify-between gap-4">
                                                <dt className="text-muted-foreground">
                                                    Package code
                                                </dt>
                                                <dd className="font-mono tracking-wide">
                                                    {waiver.packageCode}
                                                </dd>
                                            </div>
                                        ) : null}
                                    </dl>
                                    {canEmailShippingInstructions ? (
                                        <>
                                            <Form
                                                {...shippingInstructions.form(
                                                    ids,
                                                )}
                                                options={{
                                                    preserveScroll: true,
                                                }}
                                            >
                                                {({ processing }) => (
                                                    <Button
                                                        type="submit"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={processing}
                                                    >
                                                        <Mail />
                                                        {waiver.shippingInstructionsSentAt
                                                            ? 'Resend shipping instructions'
                                                            : 'Email shipping instructions'}
                                                    </Button>
                                                )}
                                            </Form>
                                            <p className="text-muted-foreground text-sm">
                                                Includes a slip to print and put
                                                in the package.
                                            </p>
                                        </>
                                    ) : waiver.signerEmail ? (
                                        <p className="text-muted-foreground text-sm">
                                            Add a mailing address in{' '}
                                            <Link
                                                href={editShop(slug)}
                                                className="underline underline-offset-4"
                                            >
                                                shop settings
                                            </Link>{' '}
                                            before emailing shipping
                                            instructions.
                                        </p>
                                    ) : null}
                                </>
                            ) : (
                                <Form
                                    {...renew.form(ids)}
                                    options={{ preserveScroll: true }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="outline"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            <RefreshCw />
                                            {waiver.isExpired
                                                ? 'Issue a new link'
                                                : 'Renew link'}
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </CardContent>
                    </CardPanel>

                    <CardPanel>
                        <CardHeader>
                            <CardTitle>Customer</CardTitle>
                            <CardDescription>
                                {waiver.customer
                                    ? 'This waiver covers every future intake for this customer.'
                                    : waiver.signerName
                                      ? 'Create a customer from the signature, or assign someone already in the shop.'
                                      : 'Assign this waiver when you know who signed it.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            {waiver.customer ? (
                                <Link
                                    href={showCustomer([
                                        slug,
                                        waiver.customer.id,
                                    ])}
                                    className="text-sm font-medium hover:underline"
                                >
                                    {waiver.customer.name}
                                </Link>
                            ) : (
                                <>
                                    {waiver.signerName ? (
                                        <Form
                                            {...createCustomer.form(ids)}
                                            className="space-y-3"
                                            options={{
                                                preserveScroll: true,
                                            }}
                                        >
                                            {({ processing }) => (
                                                <>
                                                    <p className="text-sm">
                                                        <span className="font-medium">
                                                            {waiver.signerName}
                                                        </span>
                                                        {waiver.signerEmail ? (
                                                            <span className="text-muted-foreground">
                                                                {' '}
                                                                ·{' '}
                                                                {
                                                                    waiver.signerEmail
                                                                }
                                                            </span>
                                                        ) : null}
                                                    </p>
                                                    <Button
                                                        type="submit"
                                                        disabled={processing}
                                                    >
                                                        <UserPlus /> Create
                                                        customer from waiver
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                    ) : null}
                                    {waiver.signerName ? <Separator /> : null}
                                    <Form
                                        {...update.form.patch(ids)}
                                        className="space-y-4"
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <FormField
                                                    id="customer_id"
                                                    label={
                                                        waiver.signerName
                                                            ? 'Assign an existing customer'
                                                            : 'Assign to'
                                                    }
                                                    error={errors.customer_id}
                                                >
                                                    <NativeSelect
                                                        id="customer_id"
                                                        name="customer_id"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            Choose a customer
                                                        </option>
                                                        {customers.map(
                                                            (customer) => (
                                                                <option
                                                                    key={
                                                                        customer.id
                                                                    }
                                                                    value={
                                                                        customer.id
                                                                    }
                                                                >
                                                                    {
                                                                        customer.name
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </NativeSelect>
                                                </FormField>
                                                <Button
                                                    type="submit"
                                                    variant={
                                                        waiver.signerName
                                                            ? 'outline'
                                                            : 'default'
                                                    }
                                                    disabled={
                                                        processing ||
                                                        customers.length === 0
                                                    }
                                                >
                                                    Assign customer
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                </>
                            )}
                        </CardContent>
                    </CardPanel>
                </div>
            </div>
        </>
    );
}

WaiversShow.layout = (props: {
    currentTeam: { slug: string };
    waiver: Waiver;
}) => ({
    breadcrumbs: [
        { title: 'Waivers', href: index(props.currentTeam.slug) },
        {
            title: `Waiver #${props.waiver.id}`,
            href: show([props.currentTeam.slug, props.waiver.id]),
        },
    ],
});
