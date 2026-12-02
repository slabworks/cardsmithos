import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';
import { index as directory } from '@/routes/directory';

export default function PublicLayout({ children }: PropsWithChildren) {
    const {
        component,
        props: { auth, currentTeam, shop },
    } = usePage<{ shop?: { name: string; logoUrl: string | null } }>();
    const isInquiryForm = component === 'inquiry/create';

    return (
        <div className="bg-background text-foreground flex min-h-svh flex-col">
            <header className="border-b">
                <div className="mx-auto flex h-14 w-full max-w-5xl items-center justify-between px-4">
                    {shop ? (
                        <div className="flex items-center gap-2 font-medium">
                            {shop.logoUrl && (
                                <img
                                    src={shop.logoUrl}
                                    alt=""
                                    className="h-8 max-w-28 object-contain"
                                />
                            )}
                            {shop.name}
                        </div>
                    ) : (
                        <Link
                            href={home()}
                            className="flex items-center gap-2 font-medium"
                        >
                            <AppLogoIcon className="size-6" alt="" />
                            CardsmithOS
                        </Link>
                    )}
                    {!shop && !isInquiryForm ? (
                        <nav className="flex items-center gap-2 text-sm">
                            <Button variant="ghost" size="sm" asChild>
                                <Link href={directory()}>Directory</Link>
                            </Button>
                            {auth.user && currentTeam ? (
                                <Button size="sm" asChild>
                                    <Link href={dashboard(currentTeam.slug)}>
                                        Dashboard
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Button variant="ghost" size="sm" asChild>
                                        <Link href={login()}>Log in</Link>
                                    </Button>
                                    <Button size="sm" asChild>
                                        <Link href={register()}>
                                            Start free
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </nav>
                    ) : null}
                </div>
            </header>
            <main
                className={`mx-auto w-full max-w-5xl flex-1 px-4 ${isInquiryForm ? 'py-3 sm:py-6' : 'py-8'}`}
            >
                {children}
            </main>
        </div>
    );
}
