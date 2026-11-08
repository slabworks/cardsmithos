import { Form, Head, Link } from '@inertiajs/react';
import { useState, type PropsWithChildren } from 'react';
import FormField from '@/components/form-field';
import InquiryShippingEstimator, {
    type ShippingPrices,
} from '@/components/inquiry-shipping-estimator';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WaiverCardRoster from '@/components/waiver-card-roster';
import { show } from '@/routes/directory';
import { search, store } from '@/routes/inquiry';
import type { Option } from '@/types';

type Props = {
    shop: { name: string; slug: string };
    contact: { name: string; email: string } | null;
    tcgs: Option[];
    cardIssues: Option[];
    catalogGames: string[];
    shippingPrices: ShippingPrices;
};

function InquirySection({
    number,
    title,
    description,
    children,
}: PropsWithChildren<{ number: string; title: string; description: string }>) {
    return (
        <section
            aria-labelledby={`inquiry-section-${number}`}
            className="grid gap-5 border-t pt-8 md:grid-cols-[220px_1fr]"
        >
            <div className="space-y-2">
                <p className="text-muted-foreground text-sm">{number}</p>
                <h2
                    id={`inquiry-section-${number}`}
                    className="text-2xl font-semibold tracking-tight"
                >
                    {title}
                </h2>
                <p className="text-muted-foreground text-sm">{description}</p>
            </div>
            <div className="min-w-0 space-y-5">{children}</div>
        </section>
    );
}

export default function CreateInquiry({
    shop,
    contact,
    tcgs,
    cardIssues,
    catalogGames,
    shippingPrices,
}: Props) {
    const [cardsReady, setCardsReady] = useState(false);

    return (
        <>
            <Head title={`Inquiry · ${shop.name}`} />
            <div className="space-y-8 pb-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link
                        href={show(shop.slug)}
                        className="text-sm font-medium underline underline-offset-4"
                    >
                        Back to {shop.name}
                    </Link>
                    <span className="bg-muted rounded-full px-3 py-1 text-xs">
                        No account needed
                    </span>
                </div>
                <header className="max-w-2xl space-y-3">
                    <p className="text-primary text-xs font-bold tracking-widest uppercase">
                        {shop.name} / Customer care
                    </p>
                    <h1 className="text-4xl font-semibold tracking-tight sm:text-5xl">
                        Let’s see what we can restore.
                    </h1>
                    <p className="text-muted-foreground text-lg">
                        Show us your cards. Tell us what matters. We’ll help you
                        find the next step.
                    </p>
                </header>
                <Form {...store.form(shop.slug)} className="space-y-10">
                    {({ errors, processing, progress }) => (
                        <>
                            {Object.keys(errors).length > 0 ? (
                                <p
                                    role="alert"
                                    className="text-destructive rounded-lg border border-current p-4 text-sm"
                                >
                                    Please check the highlighted fields below
                                    before sending your inquiry.
                                </p>
                            ) : null}
                            <InquirySection
                                number="01"
                                title="Your cards & photos"
                                description="Add each card separately so its details, condition notes, and damage photos stay together."
                            >
                                <p className="text-muted-foreground text-sm">
                                    Match the exact set and collector number in
                                    the catalog, or enter the details manually.
                                    Include front and back photos, then a
                                    close-up of any damage in angled light.
                                </p>
                                <WaiverCardRoster
                                    searchUrl={search.url(shop.slug)}
                                    tcgs={tcgs}
                                    issueOptions={cardIssues}
                                    catalogGames={catalogGames}
                                    errors={errors}
                                    disabled={processing}
                                    damagePhotos
                                    wizard
                                    onReadyChange={setCardsReady}
                                />
                            </InquirySection>
                            <InquirySection
                                number="02"
                                title="Your details"
                                description="Tell the shop how to reach you about your cards."
                            >
                                <fieldset
                                    disabled={processing}
                                    className="grid gap-4 sm:grid-cols-2"
                                >
                                    <FormField
                                        id="name"
                                        label="Your name"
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
                                        label="Email address"
                                        error={errors.email}
                                        hint="Use this email when signing your waiver so the shop can connect your records."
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
                                </fieldset>
                            </InquirySection>
                            <InquirySection
                                number="03"
                                title="Shipping"
                                description="Plan ahead, but wait for the shop’s instructions before sending your cards."
                            >
                                <InquiryShippingEstimator
                                    prices={shippingPrices}
                                />
                            </InquirySection>
                            <InquirySection
                                number="04"
                                title="Review & send"
                                description="A conversation before a commitment."
                            >
                                <p className="text-muted-foreground text-sm">
                                    Check your card details, photos, and email
                                    above. Include what you’d like improved in
                                    each card’s condition notes.
                                </p>
                                <p className="text-muted-foreground text-sm">
                                    The shop will review your inquiry before any
                                    work is agreed. Sending this form does not
                                    authorize repairs. Repair outcomes and
                                    grading results cannot be promised.
                                </p>
                                {progress ? (
                                    <p role="status" className="text-sm">
                                        Uploading photos: {progress.percentage}%
                                    </p>
                                ) : null}
                                {!cardsReady ? (
                                    <p className="text-muted-foreground text-sm">
                                        Finish the card wizard above before
                                        sending your inquiry.
                                    </p>
                                ) : null}
                                <Button
                                    type="submit"
                                    disabled={processing || !cardsReady}
                                >
                                    {processing ? 'Sending…' : 'Send inquiry'}
                                </Button>
                            </InquirySection>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
