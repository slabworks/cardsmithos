import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useRef, useState } from 'react';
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

export default function CreateInquiry({
    shop,
    contact,
    tcgs,
    cardIssues,
    catalogGames,
    shippingPrices,
}: Props) {
    const [cardsReady, setCardsReady] = useState(false);
    const [inPersonDropOff, setInPersonDropOff] = useState(false);
    const [step, setStep] = useState(0);
    const [name, setName] = useState(contact?.name ?? '');
    const [email, setEmail] = useState(contact?.email ?? '');
    const headingRef = useRef<HTMLHeadingElement>(null);
    const detailsRef = useRef<HTMLFieldSetElement>(null);
    const steps = ['Your cards', 'Your details', 'Ready to send'];

    function goToStep(next: number) {
        setStep(next);
        requestAnimationFrame(() => {
            headingRef.current?.focus({ preventScroll: true });
            headingRef.current?.scrollIntoView({ block: 'start' });
        });
    }

    function continueFromDetails() {
        for (const input of detailsRef.current?.querySelectorAll('input') ??
            []) {
            input.setCustomValidity(
                input.value.trim() ? '' : 'Please fill out this field.',
            );
            if (!input.reportValidity()) return;
        }
        goToStep(2);
    }

    return (
        <>
            <Head title={`Inquiry · ${shop.name}`} />
            <div className="mx-auto max-w-lg space-y-5 pb-4">
                <div className="flex items-center justify-between gap-4">
                    <Link
                        href={show(shop.slug)}
                        className="text-muted-foreground flex min-h-11 min-w-0 items-center gap-2 text-sm"
                    >
                        <ArrowLeft
                            className="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span className="truncate">{shop.name}</span>
                    </Link>
                    <ol
                        aria-label="Inquiry progress"
                        className="flex shrink-0 gap-1.5"
                    >
                        {steps.map((label, index) => (
                            <li
                                key={label}
                                aria-current={
                                    step === index ? 'step' : undefined
                                }
                                className={`h-1.5 w-6 rounded-full ${index <= step ? 'bg-primary' : 'bg-muted'}`}
                            >
                                <span className="sr-only">
                                    {index + 1}. {label}
                                </span>
                            </li>
                        ))}
                    </ol>
                </div>
                <header>
                    <h1
                        id="inquiry-heading"
                        ref={headingRef}
                        tabIndex={-1}
                        className="scroll-mt-4 text-2xl font-semibold tracking-tight outline-none"
                    >
                        {steps[step]}
                    </h1>
                </header>
                <Form
                    {...store.form(shop.slug)}
                    noValidate
                    className="space-y-6"
                    onBefore={() => step === 2 && cardsReady}
                    onError={(errors) =>
                        goToStep(
                            Object.keys(errors).some(
                                (key) =>
                                    key === 'cards' || key.startsWith('cards.'),
                            )
                                ? 0
                                : 1,
                        )
                    }
                >
                    {({ errors, processing, progress }) => (
                        <>
                            {Object.keys(errors).length > 0 ? (
                                <p
                                    role="alert"
                                    className="text-destructive rounded-lg border border-current p-4 text-sm"
                                >
                                    Please check the highlighted fields.
                                </p>
                            ) : null}
                            <section
                                hidden={step !== 0}
                                aria-labelledby="inquiry-heading"
                            >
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
                            </section>
                            <section
                                hidden={step !== 1}
                                aria-labelledby="inquiry-heading"
                            >
                                <fieldset
                                    ref={detailsRef}
                                    disabled={processing}
                                    className="grid gap-4"
                                >
                                    <FormField
                                        id="name"
                                        label="Name"
                                        error={errors.name}
                                    >
                                        <Input
                                            id="name"
                                            name="name"
                                            className="h-12 text-base"
                                            autoComplete="name"
                                            required
                                            maxLength={255}
                                            value={name}
                                            onChange={(event) => {
                                                event.target.setCustomValidity(
                                                    '',
                                                );
                                                setName(event.target.value);
                                            }}
                                        />
                                    </FormField>
                                    <FormField
                                        id="email"
                                        label="Email"
                                        error={errors.email}
                                    >
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            className="h-12 text-base"
                                            autoComplete="email"
                                            required
                                            maxLength={255}
                                            value={email}
                                            onChange={(event) => {
                                                event.target.setCustomValidity(
                                                    '',
                                                );
                                                setEmail(event.target.value);
                                            }}
                                        />
                                    </FormField>
                                </fieldset>
                            </section>
                            <section
                                hidden={step !== 2}
                                aria-labelledby="inquiry-heading"
                                className="space-y-4"
                            >
                                <div className="bg-muted rounded-xl p-4 text-sm">
                                    <p className="font-medium">{name}</p>
                                    <p className="text-muted-foreground break-all">
                                        {email}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="link"
                                        className="h-11 px-0"
                                        onClick={() => goToStep(1)}
                                    >
                                        Edit
                                    </Button>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="min-h-11 w-full"
                                    onClick={() => goToStep(0)}
                                >
                                    Edit cards
                                </Button>
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        name="in_person_drop_off"
                                        value="1"
                                        checked={inPersonDropOff}
                                        onChange={(event) =>
                                            setInPersonDropOff(
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    In-person drop-off
                                </label>
                                {!inPersonDropOff && (
                                    <details className="rounded-xl border p-4">
                                        <summary className="cursor-pointer py-2 text-sm font-medium">
                                            Shipping estimate
                                        </summary>
                                        <div className="pt-4">
                                            <InquiryShippingEstimator
                                                prices={shippingPrices}
                                            />
                                        </div>
                                    </details>
                                )}
                                <p className="text-muted-foreground text-sm">
                                    We’ll email you next steps.
                                    {!inPersonDropOff && ' Don’t ship yet.'}
                                </p>
                                <details className="text-muted-foreground text-xs">
                                    <summary className="flex min-h-11 cursor-pointer items-center underline underline-offset-4">
                                        Before you send
                                    </summary>
                                    <p className="pb-3">
                                        Sending an inquiry doesn’t authorize
                                        repairs. Repair and grading results
                                        aren’t guaranteed.
                                    </p>
                                </details>
                                {progress ? (
                                    <p role="status" className="text-sm">
                                        Uploading photos: {progress.percentage}%
                                    </p>
                                ) : null}
                                <Button
                                    type="submit"
                                    className="min-h-12 w-full text-base"
                                    disabled={processing || !cardsReady}
                                >
                                    {processing ? 'Sending…' : 'Send inquiry'}
                                </Button>
                            </section>
                            {step === 1 || (step === 0 && cardsReady) ? (
                                <div className="bg-background sticky bottom-0 flex gap-3 border-t py-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                                    {step > 0 ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="text-foreground min-h-12 min-w-20 shrink-0 appearance-none"
                                            disabled={processing}
                                            onClick={() => goToStep(step - 1)}
                                        >
                                            Back
                                        </Button>
                                    ) : null}
                                    <Button
                                        type="button"
                                        className="min-h-12 flex-1 appearance-none text-base"
                                        disabled={processing || !cardsReady}
                                        onClick={() =>
                                            step === 0
                                                ? goToStep(1)
                                                : continueFromDetails()
                                        }
                                    >
                                        Continue
                                    </Button>
                                </div>
                            ) : null}
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
