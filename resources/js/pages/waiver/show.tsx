import { Form, Head } from '@inertiajs/react';
import { CheckCircle2, Clock } from 'lucide-react';
import WaiverCardRoster, {
    WaiverCardList,
} from '@/components/waiver-card-roster';
import type {
    SuggestedWaiverCard,
    WaiverCard,
} from '@/components/waiver-card-roster';
import type { Option } from '@/types';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';

type Props = {
    waiver: {
        cards: WaiverCard[];
        isSigned: boolean;
        isExpired: boolean;
        expiresAt: string;
        signedAt: string | null;
        signerName: string | null;
        shippingInstructionsSent: boolean;
        agreementText: string;
    };
    shop: { name: string; contactEmail: string | null };
    suggestedCards: SuggestedWaiverCard[];
    inquiryContact: { name: string; email: string } | null;
    estimateContact: { name: string; email: string } | null;
    customer: { name: string; email: string | null } | null;
    signUrl: string | null;
    searchUrl: string | null;
    tcgs: Option[];
    catalogGames: string[];
};

export default function WaiverShow({
    waiver,
    shop,
    customer,
    inquiryContact,
    estimateContact,
    suggestedCards,
    signUrl,
    searchUrl,
    tcgs,
    catalogGames,
}: Props) {
    const contact = estimateContact ?? customer ?? inquiryContact;
    return (
        <>
            <Head title={`Service waiver — ${shop.name}`} />

            <div className="mx-auto flex max-w-2xl flex-col gap-6">
                <Heading
                    title="Service waiver"
                    description={`${shop.name} needs your agreement before working on your cards.`}
                />

                {waiver.isSigned ? (
                    <Alert>
                        <CheckCircle2 />
                        <AlertTitle>Signed</AlertTitle>
                        <AlertDescription>
                            Signed by {waiver.signerName} on{' '}
                            {formatDate(waiver.signedAt)}.{' '}
                            {waiver.shippingInstructionsSent
                                ? 'Shipping instructions and a package slip were emailed to you.'
                                : `${shop.name} has your signed waiver. Contact the shop to arrange delivery of your cards.`}
                        </AlertDescription>
                    </Alert>
                ) : waiver.isExpired ? (
                    <Alert variant="destructive">
                        <Clock />
                        <AlertTitle>This link has expired</AlertTitle>
                        <AlertDescription>
                            Ask {shop.name}
                            {shop.contactEmail
                                ? ` (${shop.contactEmail})`
                                : ''}{' '}
                            to send you a new signing link.
                        </AlertDescription>
                    </Alert>
                ) : null}

                <CardPanel>
                    <CardHeader>
                        <CardTitle>Agreement</CardTitle>
                        <CardDescription>
                            {customer
                                ? `Prepared for ${customer.name}`
                                : shop.name}
                            {!waiver.isSigned && !waiver.isExpired
                                ? ` · link valid until ${formatDate(waiver.expiresAt)}`
                                : ''}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="prose prose-sm dark:prose-invert max-h-96 overflow-y-auto rounded-md border p-4 text-sm leading-6 whitespace-pre-wrap">
                            {waiver.agreementText}
                        </div>
                    </CardContent>
                </CardPanel>

                {waiver.isSigned && waiver.cards.length > 0 ? (
                    <CardPanel>
                        <CardHeader>
                            <CardTitle>Cards you’re sending</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <WaiverCardList cards={waiver.cards} />
                        </CardContent>
                    </CardPanel>
                ) : null}

                {signUrl ? (
                    <CardPanel>
                        <CardHeader>
                            <CardTitle>Your cards and signature</CardTitle>
                            <CardDescription>
                                Type your full name as your signature.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                action={signUrl}
                                method="post"
                                className="space-y-5"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        {searchUrl ? (
                                            <WaiverCardRoster
                                                suggestedCards={suggestedCards}
                                                searchUrl={searchUrl}
                                                tcgs={tcgs}
                                                catalogGames={catalogGames}
                                                errors={errors}
                                                disabled={processing}
                                            />
                                        ) : null}
                                        <h2 className="border-t pt-5 text-lg font-semibold">
                                            Sign
                                        </h2>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <FormField
                                                id="signer_name"
                                                label="Full name"
                                                error={errors.signer_name}
                                            >
                                                <Input
                                                    id="signer_name"
                                                    name="signer_name"
                                                    required
                                                    autoComplete="name"
                                                    defaultValue={
                                                        contact?.name ?? ''
                                                    }
                                                />
                                            </FormField>
                                            <FormField
                                                id="signer_email"
                                                label="Email"
                                                error={errors.signer_email}
                                            >
                                                <Input
                                                    id="signer_email"
                                                    name="signer_email"
                                                    type="email"
                                                    required
                                                    autoComplete="email"
                                                    defaultValue={
                                                        contact?.email ?? ''
                                                    }
                                                />
                                            </FormField>
                                        </div>
                                        <div className="flex items-start gap-3">
                                            <Checkbox
                                                id="agreed"
                                                name="agreed"
                                                value="1"
                                                required
                                            />
                                            <Label
                                                htmlFor="agreed"
                                                className="leading-5"
                                            >
                                                I have read and agree to the
                                                terms above.
                                            </Label>
                                        </div>
                                        {errors.agreed ? (
                                            <p className="text-destructive text-sm">
                                                {errors.agreed}
                                            </p>
                                        ) : null}
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Sign waiver
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </CardPanel>
                ) : null}
            </div>
        </>
    );
}
