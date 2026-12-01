import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, MapPin } from 'lucide-react';
import Heading from '@/components/heading';
import { ShopContactList, shopLocation } from '@/components/shop-profile-card';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index } from '@/routes/directory';
import { create as createInquiry } from '@/routes/inquiry';
import type { DirectoryShop } from '@/types';

type Props = {
    shop: DirectoryShop;
};

export default function DirectoryShow({ shop }: Props) {
    const location = shopLocation(shop);
    const { inquiriesEnabled } = usePage().props;

    return (
        <>
            <Head title={shop.name} />

            <div className="flex flex-col gap-8">
                <Button variant="ghost" size="sm" asChild className="w-fit">
                    <Link href={index()}>
                        <ArrowLeft /> All shops
                    </Link>
                </Button>

                <div className="space-y-2">
                    <Heading as="h1" title={shop.name} />
                    {location ? (
                        <p className="text-muted-foreground flex items-center gap-1 text-sm">
                            <MapPin className="size-4" /> {location}
                        </p>
                    ) : null}
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <div className="md:col-span-2">
                        {shop.bio ? (
                            <p className="text-base leading-7 whitespace-pre-wrap">
                                {shop.bio}
                            </p>
                        ) : (
                            <p className="text-muted-foreground">
                                This shop hasn't written a bio yet.
                            </p>
                        )}
                    </div>
                    <CardPanel>
                        <CardHeader>
                            <CardTitle>Get in touch</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ShopContactList shop={shop} />
                            {inquiriesEnabled && (
                                <Button asChild className="mt-4 w-full">
                                    <Link href={createInquiry(shop.slug)}>
                                        Start an inquiry
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </CardPanel>
                </div>
            </div>
        </>
    );
}
