import { Form, Head, Link } from '@inertiajs/react';
import { Compass, Search } from 'lucide-react';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import ShopProfileCard from '@/components/shop-profile-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { index } from '@/routes/directory';
import type { DirectoryShop, Paginated } from '@/types';

type Props = {
    shops: Paginated<DirectoryShop>;
    countries: string[];
    filters: { search: string; country: string };
};

export default function DirectoryIndex({ shops, countries, filters }: Props) {
    const filtering = Boolean(filters.search || filters.country);

    return (
        <>
            <Head title="Find a card repair shop">
                <meta
                    head-key="description"
                    name="description"
                    content="Find independent trading card repair and restoration shops. Reach out directly to ask about services and pricing."
                />
            </Head>

            <div className="flex flex-col gap-8">
                <Heading
                    title="Find a card repair shop"
                    description="Independent restoration specialists. Reach out directly to ask about services and pricing."
                />

                <Form
                    {...index.form.get()}
                    className="flex flex-wrap items-center gap-2"
                    options={{ preserveState: true, replace: true }}
                >
                    <div className="relative w-full max-w-sm">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            name="search"
                            defaultValue={filters.search}
                            placeholder="Shop name or city"
                            className="pl-9"
                        />
                    </div>
                    <div className="w-40">
                        <NativeSelect
                            name="country"
                            defaultValue={filters.country}
                            aria-label="Country"
                        >
                            <option value="">Any country</option>
                            {countries.map((country) => (
                                <option key={country} value={country}>
                                    {country}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                    {filtering ? (
                        <Button variant="ghost" asChild>
                            <Link href={index()}>Clear</Link>
                        </Button>
                    ) : null}
                </Form>

                {shops.data.length === 0 ? (
                    <EmptyState
                        icon={Compass}
                        title="No shops found"
                        description={
                            filtering
                                ? 'Try a broader search.'
                                : 'Shops appear here once they opt in to the directory.'
                        }
                    />
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {shops.data.map((shop) => (
                            <ShopProfileCard key={shop.slug} shop={shop} />
                        ))}
                    </div>
                )}

                <Pagination paginator={shops} />
            </div>
        </>
    );
}
