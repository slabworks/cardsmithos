import { Link } from '@inertiajs/react';
import { Instagram, Mail, MapPin, Music2, Phone } from 'lucide-react';
import {
    Card as CardPanel,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { show } from '@/routes/directory';
import type { DirectoryShop } from '@/types';

export function shopLocation(shop: DirectoryShop): string | null {
    return [shop.locationName, shop.country].filter(Boolean).join(', ') || null;
}

export function ShopContactList({ shop }: { shop: DirectoryShop }) {
    const rows = [
        shop.contactEmail && {
            icon: Mail,
            label: shop.contactEmail,
            href: `mailto:${shop.contactEmail}`,
        },
        shop.contactPhone && {
            icon: Phone,
            label: shop.contactPhone,
            href: `tel:${shop.contactPhone}`,
        },
        shop.instagramHandle && {
            icon: Instagram,
            label: `@${shop.instagramHandle}`,
            href: `https://instagram.com/${shop.instagramHandle}`,
        },
        shop.tiktokHandle && {
            icon: Music2,
            label: `@${shop.tiktokHandle}`,
            href: `https://www.tiktok.com/@${shop.tiktokHandle}`,
        },
    ].filter(Boolean) as { icon: typeof Mail; label: string; href: string }[];

    if (rows.length === 0) {
        return (
            <p className="text-muted-foreground text-sm">
                No contact details listed.
            </p>
        );
    }

    return (
        <ul className="space-y-2 text-sm">
            {rows.map((row) => (
                <li key={row.href} className="flex items-center gap-2">
                    <row.icon className="text-muted-foreground size-4" />
                    <a
                        href={row.href}
                        target="_blank"
                        rel="noreferrer"
                        className="underline-offset-4 hover:underline"
                    >
                        {row.label}
                    </a>
                </li>
            ))}
        </ul>
    );
}

export default function ShopProfileCard({ shop }: { shop: DirectoryShop }) {
    const location = shopLocation(shop);

    return (
        <CardPanel className="h-full">
            <CardHeader>
                {shop.logoUrl && (
                    <img
                        src={shop.logoUrl}
                        alt=""
                        className="size-12 object-contain"
                    />
                )}
                <CardTitle>
                    <h2 className="text-base leading-none font-semibold">
                        <Link
                            href={show(shop.slug)}
                            className="underline-offset-4 hover:underline"
                        >
                            {shop.name}
                        </Link>
                    </h2>
                </CardTitle>
                {location ? (
                    <CardDescription className="flex items-center gap-1">
                        <MapPin className="size-3.5" /> {location}
                    </CardDescription>
                ) : null}
            </CardHeader>
            <CardContent className="space-y-4">
                {shop.bio ? (
                    <p className="text-muted-foreground line-clamp-3 text-sm">
                        {shop.bio}
                    </p>
                ) : null}
                <ShopContactList shop={shop} />
            </CardContent>
        </CardPanel>
    );
}
