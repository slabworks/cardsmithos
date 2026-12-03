import { Form, Head, Link } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import FormField from '@/components/form-field';
import { InquiryAnnotatedPhoto } from '@/components/inquiry-photo-annotations';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { useClipboard } from '@/hooks/use-clipboard';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { show as customerShow } from '@/routes/customers';
import { show as estimateShow } from '@/routes/estimates';
import { store as prepareWaiver } from '@/routes/inquiries/waiver';
import { confirm, index } from '@/routes/inquiries';
import { store as createInquiryEstimate } from '@/routes/inquiries/estimates';
import InputError from '@/components/input-error';
import { show as waiverShow, renew as renewWaiver } from '@/routes/waivers';

type Props = {
    inquiry: {
        id: number;
        name: string;
        email: string;
        inPersonDropOff: boolean;
        confirmed: boolean;
        waiverId: number | null;
        waiverSigningUrl: string | null;
        waiverLinkExpired: boolean;
        customer: { id: number; name: string } | null;
        cards: {
            name: string;
            tcg: string;
            collector_number: string | null;
            set_name: string | null;
            notes: string | null;
            issueLabels: string[];
            imageUrl: string | null;
            photos: {
                id: number;
                url: string;
                annotations: { x: number; y: number; label: string }[];
            }[];
        }[];
    };
    waivers: {
        id: number;
        signer_name: string;
        signed_at: string;
        customer_id: number | null;
    }[];
    customers: { id: number; name: string }[];
    estimates: { id: number; status: string; inquiry_id: number | null }[];
};

export default function InquiryShow({
    inquiry,
    waivers,
    customers,
    estimates,
}: Props) {
    const slug = useCurrentTeamSlug();
    const [copiedText, copy] = useClipboard();
    const [waiverId, setWaiverId] = useState(
        waivers
            .find((waiver) => waiver.id === inquiry.waiverId)
            ?.id.toString() ??
            (waivers.length === 1 ? String(waivers[0].id) : ''),
    );
    const latestQuote = estimates.find(
        (estimate) => estimate.inquiry_id === inquiry.id,
    );
    const selectedWaiver = waivers.find(
        (waiver) => String(waiver.id) === waiverId,
    );
    return (
        <>
            <Head title={`Inquiry from ${inquiry.name}`} />
            <div className="mx-auto w-full max-w-4xl space-y-6 p-4 md:p-6">
                <Link href={index(slug)} className="text-sm underline">
                    All inquiries
                </Link>
                <h1 className="text-xl font-semibold tracking-tight">
                    Inquiry from {inquiry.name}
                </h1>
                <div className="flex flex-wrap items-center gap-3">
                    <p className="text-muted-foreground text-sm">
                        {inquiry.email}
                    </p>
                    {inquiry.inPersonDropOff && (
                        <p className="text-sm font-medium">
                            In-person drop-off
                        </p>
                    )}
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
                    <h2 className="text-lg font-semibold">Quote the repair</h2>
                    <p className="text-muted-foreground text-sm">
                        Price the cards below and send the estimate for
                        approval. Open a responded estimate to start intake with
                        the approved cards.
                    </p>
                    <div className="flex flex-wrap items-center gap-3">
                        {latestQuote ? (
                            <Button asChild>
                                <Link
                                    href={estimateShow([slug, latestQuote.id])}
                                >
                                    {latestQuote.status === 'draft'
                                        ? 'Continue draft'
                                        : latestQuote.status === 'responded'
                                          ? 'Review decision and continue intake'
                                          : 'View sent estimate'}
                                </Link>
                            </Button>
                        ) : null}
                        {latestQuote?.status !== 'draft' ? (
                            <Form
                                {...createInquiryEstimate.form([
                                    slug,
                                    inquiry.id,
                                ])}
                            >
                                {({ processing, errors }) => (
                                    <div className="space-y-2">
                                        <Button
                                            variant={
                                                latestQuote
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            disabled={processing}
                                        >
                                            {processing
                                                ? 'Opening estimate…'
                                                : latestQuote
                                                  ? 'Create revised estimate'
                                                  : 'Create estimate'}
                                        </Button>
                                        <InputError message={errors.estimate} />
                                    </div>
                                )}
                            </Form>
                        ) : null}
                    </div>
                    {estimates.length ? (
                        <div className="flex flex-wrap gap-3">
                            {estimates.map((estimate) => (
                                <Link
                                    key={estimate.id}
                                    className="text-sm underline"
                                    href={estimateShow([slug, estimate.id])}
                                >
                                    Estimate #{estimate.id} · {estimate.status}
                                </Link>
                            ))}
                        </div>
                    ) : null}
                </section>
                <section
                    id="intake-waiver"
                    className="scroll-mt-6 space-y-4 rounded-xl border p-5"
                >
                    <h2 className="text-lg font-semibold">
                        Confirm the waiver and customer
                    </h2>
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
                                </>
                            ) : null}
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
                        <div className="space-y-3">
                            <p className="text-muted-foreground text-sm">
                                {inquiry.waiverLinkExpired
                                    ? 'The signing link has expired. Renew it to let the customer continue from their estimate.'
                                    : inquiry.waiverId
                                      ? 'Once the customer signs with their inquiry email, confirm the signature here to continue intake.'
                                      : 'Prepare a signing link for this customer. The link will also appear on their estimate after they approve a repair.'}
                            </p>
                            {inquiry.waiverId ? (
                                <div className="flex flex-wrap gap-2">
                                    {inquiry.waiverLinkExpired ? (
                                        <Form
                                            {...renewWaiver.form([
                                                slug,
                                                inquiry.waiverId,
                                            ])}
                                            options={{ preserveScroll: true }}
                                        >
                                            {({ processing }) => (
                                                <Button disabled={processing}>
                                                    Renew signing link
                                                </Button>
                                            )}
                                        </Form>
                                    ) : null}
                                    {inquiry.waiverSigningUrl ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={async () => {
                                                if (
                                                    !(await copy(
                                                        inquiry.waiverSigningUrl!,
                                                    ))
                                                )
                                                    toast.error(
                                                        'Could not copy the link. Open the waiver to copy it manually.',
                                                    );
                                            }}
                                        >
                                            {copiedText ===
                                            inquiry.waiverSigningUrl ? (
                                                <Check />
                                            ) : (
                                                <Copy />
                                            )}
                                            {copiedText ===
                                            inquiry.waiverSigningUrl
                                                ? 'Copied'
                                                : 'Copy signing link'}
                                        </Button>
                                    ) : null}
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={waiverShow([
                                                slug,
                                                inquiry.waiverId,
                                            ])}
                                        >
                                            Manage waiver
                                        </Link>
                                    </Button>
                                </div>
                            ) : (
                                <Form
                                    {...prepareWaiver.form([slug, inquiry.id])}
                                >
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            disabled={processing}
                                        >
                                            Prepare waiver link
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </div>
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
                            <div className="space-y-2">
                                <h4 className="text-sm font-semibold">
                                    Customer reported issues
                                </h4>
                                {card.issueLabels.length ? (
                                    <ul className="flex flex-wrap gap-2">
                                        {card.issueLabels.map((label) => (
                                            <li
                                                key={label}
                                                className="bg-muted rounded-full border px-3 py-1 text-sm"
                                            >
                                                {label}
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    <p className="text-muted-foreground text-sm">
                                        No issues selected in this older
                                        inquiry.
                                    </p>
                                )}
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
                                <div className="grid items-start gap-6 md:grid-cols-2">
                                    {card.photos.map((photo, photoIndex) => (
                                        <div
                                            key={photo.id}
                                            className="space-y-3"
                                        >
                                            <a
                                                href={photo.url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="block"
                                                aria-label={`Open original photo ${photoIndex + 1} of ${card.name}`}
                                            >
                                                <InquiryAnnotatedPhoto
                                                    url={photo.url}
                                                    name={`${card.name}, damage photo ${photoIndex + 1}`}
                                                    pins={photo.annotations}
                                                />
                                            </a>
                                            <ol className="space-y-1 text-sm">
                                                {photo.annotations.map(
                                                    (pin, pinIndex) => (
                                                        <li key={pinIndex}>
                                                            {pinIndex + 1}.{' '}
                                                            {pin.label}
                                                        </li>
                                                    ),
                                                )}
                                            </ol>
                                        </div>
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
