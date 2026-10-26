import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { show } from '@/routes/directory';

export default function InquiryReceived({
    shop,
}: {
    shop: { name: string; slug: string };
}) {
    return (
        <>
            <Head title="Inquiry received" />
            <div className="mx-auto max-w-2xl space-y-6">
                <Heading
                    title="Your inquiry has been sent"
                    description={`${shop.name} has your card details and photos. The shop can contact you at the email you provided.`}
                />
                <Button asChild variant="outline">
                    <Link href={show(shop.slug)}>Back to {shop.name}</Link>
                </Button>
            </div>
        </>
    );
}
