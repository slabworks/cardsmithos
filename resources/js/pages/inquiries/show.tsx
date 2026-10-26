import { Form, Head, Link } from '@inertiajs/react';
import { Check, Copy, Instagram } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { useClipboard } from '@/hooks/use-clipboard';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { show as customerShow } from '@/routes/customers';
import {
    create as estimateCreate,
    show as estimateShow,
} from '@/routes/estimates';
import { confirm, index } from '@/routes/inquiries';
import { show as waiverShow } from '@/routes/waivers';

type Props = {
    inquiry: {
        id: number;
        name: string;
        email: string;
        instagramHandle: string | null;
        confirmed: boolean;
        waiverId: number | null;
        customer: { id: number; name: string } | null;
        cards: {
            name: string;
            tcg: string;
            collector_number: string | null;
            set_name: string | null;
            notes: string | null;
            imageUrl: string | null;
            photos: { id: number; url: string }[];
        }[];
    };
    waivers: {
        id: number;
        signer_name: string;
        signed_at: string;
        customer_id: number | null;
    }[];
    customers: { id: number; name: string }[];
    estimates: { id: number; status: string }[];
};

export default function InquiryShow({
    inquiry,
    waivers,
    customers,
    estimates,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [copiedText, copy] = useClipboard();
    const [waiverId, setWaiverId] = useState('');
    const selectedWaiver = waivers.find(
        (waiver) => String(waiver.id) === waiverId,
    );
    return (
        <>
            <Head title={`Inquiry from ${inquiry.name}`} />
            <div className="space-y-6 p-4 md:p-6">
                <Link href={index(slug)} className="text-sm underline">
                    All inquiries
                </Link>
                <div className="flex items-center gap-2">
                    <h1 className="text-xl font-semibold tracking-tight">
                        Inquiry from {inquiry.name}
                    </h1>
                    {inquiry.instagramHandle ? (
                        <Button asChild variant="ghost" size="icon">
                            <a
                                href={`https://instagram.com/${encodeURIComponent(inquiry.instagramHandle.replace(/^@/, ''))}`}
                                target="_blank"
                                rel="noopener noreferrer"
                                aria-label={`View ${inquiry.name} on Instagram (opens in a new tab)`}
                            >
                                <Instagram aria-hidden="true" />
                            </a>
                        </Button>
                    ) : null}
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    <p className="text-muted-foreground text-sm">
                        {inquiry.email}
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={async () => {
                            if (!(await copy(inquiry.email))) {
                                toast.error(
                                    'Could not copy email. Please select and copy it manually.',
                                );
                            }
                        }}
                    >
                        {copiedText === inquiry.email ? <Check /> : <Copy />}
                        {copiedText === inquiry.email ? 'Copied' : 'Copy email'}
                    </Button>
                </div>
                <section className="space-y-4 rounded-xl border p-5">
                    <h2 className="text-lg font-semibold">Connected records</h2>
                    {inquiry.confirmed ? (
                        <div className="flex flex-wrap gap-4">
                            {inquiry.customer ? (
                                <Link
                                    className="underline"
                                    href={customerShow([
                                        slug,
                                        inquiry.customer.id,
                                    ])}
                                >
                                    {inquiry.customer.name}
                                </Link>
                            ) : null}
                            {inquiry.waiverId ? (
                                <>
                                    <Link
                                        className="underline"
                                        href={waiverShow([
                                            slug,
                                            inquiry.waiverId,
                                        ])}
                                    >
                                        Signed waiver
                                    </Link>
                                    <Link
                                        className="underline"
                                        href={estimateCreate(slug, {
                                            query: { waiver: inquiry.waiverId },
                                        })}
                                    >
                                        Create estimate
                                    </Link>
                                </>
                            ) : null}
                            {estimates.map((estimate) => (
                                <Link
                                    key={estimate.id}
                                    className="underline"
                                    href={estimateShow([slug, estimate.id])}
                                >
                                    Estimate #{estimate.id} · {estimate.status}
                                </Link>
                            ))}
                        </div>
                    ) : waivers.length ? (
                        <Form
                            {...confirm.form([slug, inquiry.id])}
                            className="max-w-xl space-y-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <p className="text-muted-foreground text-sm">
                                        These signed waivers use the same email.
                                        Confirm the person and package before
                                        linking. Confirmation creates a customer
                                        if needed.
                                    </p>
                                    <FormField
                                        id="waiver"
                                        label="Signed waiver"
                                        error={errors.service_waiver_id}
                                    >
                                        <NativeSelect
                                            id="waiver"
                                            name="service_waiver_id"
                                            required
                                            value={waiverId}
                                            onChange={(event) =>
                                                setWaiverId(event.target.value)
                                            }
                                        >
                                            <option value="">
                                                Choose a waiver
                                            </option>
                                            {waivers.map((waiver) => (
                                                <option
                                                    key={waiver.id}
                                                    value={waiver.id}
                                                >
                                                    #{waiver.id} ·{' '}
                                                    {waiver.signer_name} ·{' '}
                                                    {formatDate(
                                                        waiver.signed_at,
                                                    )}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </FormField>
                                    {selectedWaiver?.customer_id ? (
                                        <p className="text-sm">
                                            The customer already assigned to
                                            this waiver will be linked.
                                        </p>
                                    ) : customers.length ? (
                                        <FormField
                                            id="customer"
                                            label="Existing customer"
                                            error={errors.customer_id}
                                        >
                                            <NativeSelect
                                                id="customer"
                                                name="customer_id"
                                                required
                                            >
                                                <option value="">
                                                    Choose a customer
                                                </option>
                                                {customers.map((customer) => (
                                                    <option
                                                        key={customer.id}
                                                        value={customer.id}
                                                    >
                                                        {customer.name}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                        </FormField>
                                    ) : (
                                        <p className="text-sm">
                                            A customer will be created from the
                                            waiver signature.
                                        </p>
                                    )}
                                    {errors.customer_id && !customers.length ? (
                                        <p className="text-destructive text-sm">
                                            {errors.customer_id}
                                        </p>
                                    ) : null}
                                    <Button disabled={processing || !waiverId}>
                                        Confirm connection
                                    </Button>
                                </>
                            )}
                        </Form>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            No signed waivers match this email yet. Matching
                            waivers will appear here after the customer signs.
                        </p>
                    )}
                </section>
                <section className="space-y-4">
                    <h2 className="text-lg font-semibold">
                        Cards and damage photos
                    </h2>
                    {inquiry.cards.map((card, index) => (
                        <article
                            key={index}
                            className="space-y-4 rounded-xl border p-5"
                        >
                            <div className="flex items-start gap-4">
                                {card.imageUrl ? (
                                    <img
                                        src={card.imageUrl}
                                        alt={`Catalog image of ${card.name}`}
                                        className="w-28 rounded object-contain"
                                    />
                                ) : null}
                                <div className="space-y-2">
                                    <h3 className="font-semibold">
                                        {index + 1}. {card.name}
                                    </h3>
                                    <p className="text-muted-foreground text-sm">
                                        {[
                                            card.set_name,
                                            card.collector_number,
                                            card.tcg.replaceAll('_', ' '),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                </div>
                            </div>
                            <div className="bg-muted/50 space-y-2 rounded-lg p-4">
                                <h4 className="text-sm font-semibold">
                                    Customer notes
                                </h4>
                                <p className="text-sm wrap-break-word whitespace-pre-wrap">
                                    {card.notes ||
                                        'No notes provided for this card.'}
                                </p>
                            </div>
                            {card.photos.length ? (
                                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                    {card.photos.map((photo, photoIndex) => (
                                        <a
                                            key={photo.id}
                                            href={photo.url}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <img
                                                src={photo.url}
                                                alt={`${card.name}, damage photo ${photoIndex + 1}`}
                                                className="aspect-square w-full rounded border object-contain"
                                            />
                                        </a>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-muted-foreground text-sm">
                                    No damage photos uploaded.
                                </p>
                            )}
                        </article>
                    ))}
                </section>
            </div>
        </>
    );
}
