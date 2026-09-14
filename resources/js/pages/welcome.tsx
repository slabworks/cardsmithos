import { Head, Link, usePage } from '@inertiajs/react';
import {
    Camera,
    ClipboardList,
    FileText,
    MapPin,
    Package,
    Receipt,
    ShieldCheck,
    Users,
    Wallet,
} from 'lucide-react';
import type { ComponentType } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

type Feature = {
    icon: ComponentType<{ className?: string }>;
    title: string;
    description: string;
};

const features: Feature[] = [
    {
        icon: Users,
        title: 'Customers',
        description:
            'Keep every collector in one place: contact details, social handle, how they found you, and their full repair history.',
    },
    {
        icon: ClipboardList,
        title: 'Submissions',
        description:
            'Track each job from pending to complete. Every card, payment, and package lives under the submission it belongs to.',
    },
    {
        icon: ShieldCheck,
        title: 'Digital waivers',
        description:
            'Send a secure signing link. Customers sign on their phone, and work can start the moment the waiver is on file.',
    },
    {
        icon: Camera,
        title: 'Card records with photos',
        description:
            'Log the game, condition before and after, time spent, and the work you did. Attach before-and-after photos to every card.',
    },
    {
        icon: Package,
        title: 'Inbound and outbound shipping',
        description:
            'Record packages arriving at your bench and going back home, with carrier, tracking number, and cost.',
    },
    {
        icon: Wallet,
        title: 'Payments',
        description:
            'Log what was paid, when, and how. See at a glance what is still owed on a job.',
    },
    {
        icon: FileText,
        title: 'Invoices',
        description:
            'Turn a submission into a clean PDF invoice with your shop name, hourly or flat rates, extras, and tax.',
    },
    {
        icon: Receipt,
        title: 'Expenses',
        description:
            'Track supplies, equipment, shipping, and software so you know what your shop is actually earning.',
    },
    {
        icon: MapPin,
        title: 'Public directory',
        description:
            'Opt in to a find-a-repairer directory so collectors near you can discover your shop and reach out.',
    },
];

const steps = [
    {
        title: 'Add the customer',
        description: 'Name, contact, and where they found you.',
    },
    {
        title: 'Open a submission',
        description:
            'Send the waiver link. The customer signs before you touch a card.',
    },
    {
        title: 'Log the cards',
        description:
            'Condition in, condition out, time on the bench, photos, and the fee.',
    },
    {
        title: 'Get paid and ship it back',
        description:
            'Record the payment, generate the invoice, and log the return tracking.',
    },
];

export default function Welcome() {
    const { auth, currentTeam } = usePage().props;
    const dashboardUrl = currentTeam ? dashboard(currentTeam.slug) : '/';

    return (
        <>
            <Head title="Trading Card Repair CRM & Management">
                <meta
                    head-key="description"
                    name="description"
                    content="Trading card repair CRM and management software. Track submissions, manage repair jobs, waivers, invoices, and run your trading card repair shop."
                />
            </Head>

            <div className="bg-background text-foreground flex min-h-screen flex-col">
                <header className="border-b">
                    <div className="mx-auto flex w-full max-w-6xl items-center justify-between px-6 py-4">
                        <Link
                            href="/"
                            className="flex items-center gap-2 font-semibold"
                        >
                            <AppLogoIcon className="size-7" />
                            CardsmithOS
                        </Link>

                        <nav className="flex items-center gap-2">
                            <Button variant="ghost" asChild>
                                <a
                                    href="https://discord.gg/3b2TSqQ2dc"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Discord
                                </a>
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href="/directory">Find a repairer</Link>
                            </Button>
                            {auth.user ? (
                                <Button asChild>
                                    <Link href={dashboardUrl}>Dashboard</Link>
                                </Button>
                            ) : (
                                <>
                                    <Button variant="ghost" asChild>
                                        <Link href={login()}>Log in</Link>
                                    </Button>
                                    <Button asChild>
                                        <Link href={register()}>
                                            Start free trial
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                <main className="flex-1">
                    <section className="mx-auto w-full max-w-6xl px-6 pt-20 pb-16 text-center">
                        <p className="text-muted-foreground mb-4 text-sm font-medium tracking-wide uppercase">
                            Built for trading card repair shops
                        </p>
                        <h1 className="mx-auto max-w-3xl text-4xl font-semibold tracking-tight md:text-5xl">
                            The operating system for card repair and
                            restoration.
                        </h1>
                        <p className="text-muted-foreground mx-auto mt-6 max-w-2xl text-lg">
                            Customers, submissions, waivers, cards, payments,
                            shipping, invoices, and expenses. Everything a
                            repair shop needs to run a job from intake to return
                            mail, without spreadsheets or DMs.
                        </p>
                        <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
                            {auth.user ? (
                                <Button size="lg" asChild>
                                    <Link href={dashboardUrl}>
                                        Go to your dashboard
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Button size="lg" asChild>
                                        <Link href={register()}>
                                            Start your 7-day free trial
                                        </Link>
                                    </Button>
                                    <Button size="lg" variant="outline" asChild>
                                        <Link href={login()}>Log in</Link>
                                    </Button>
                                </>
                            )}
                        </div>
                        <p className="text-muted-foreground mt-4 text-sm">
                            No credit card required to start.
                        </p>
                    </section>

                    <section className="border-t">
                        <div className="mx-auto w-full max-w-6xl px-6 py-16">
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Everything a repair job touches
                            </h2>
                            <p className="text-muted-foreground mt-2 max-w-2xl">
                                Works for Pokémon, One Piece, Riftbound, Magic,
                                Lorcana, Yu-Gi-Oh!, sports cards, and any other
                                TCG you take in.
                            </p>

                            <div className="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                                {features.map((feature) => (
                                    <div
                                        key={feature.title}
                                        className="bg-card rounded-xl border p-6"
                                    >
                                        <feature.icon className="text-primary mb-4 size-6" />
                                        <h3 className="font-medium">
                                            {feature.title}
                                        </h3>
                                        <p className="text-muted-foreground mt-2 text-sm">
                                            {feature.description}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </section>

                    <section className="bg-muted/40 border-t">
                        <div className="mx-auto w-full max-w-6xl px-6 py-16">
                            <h2 className="text-2xl font-semibold tracking-tight">
                                How a job flows
                            </h2>
                            <ol className="mt-10 grid gap-6 md:grid-cols-4">
                                {steps.map((step, index) => (
                                    <li
                                        key={step.title}
                                        className="bg-card rounded-xl border p-6"
                                    >
                                        <span className="bg-primary text-primary-foreground mb-4 inline-flex size-8 items-center justify-center rounded-full text-sm font-semibold">
                                            {index + 1}
                                        </span>
                                        <h3 className="font-medium">
                                            {step.title}
                                        </h3>
                                        <p className="text-muted-foreground mt-2 text-sm">
                                            {step.description}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                        </div>
                    </section>

                    <section className="border-t">
                        <div className="mx-auto w-full max-w-6xl px-6 py-16">
                            <div className="grid items-center gap-10 md:grid-cols-2">
                                <div>
                                    <h2 className="text-2xl font-semibold tracking-tight">
                                        Built for the whole shop
                                    </h2>
                                    <p className="text-muted-foreground mt-4">
                                        Invite the people who work at your
                                        bench. Everyone on your team can manage
                                        customers, submissions, and cards. Set
                                        your own hourly or flat rates, tax, and
                                        currency in USD, CAD, or EUR.
                                    </p>
                                </div>

                                <div className="bg-card rounded-xl border p-8">
                                    <p className="text-muted-foreground text-sm font-medium">
                                        One plan
                                    </p>
                                    <p className="mt-2 text-4xl font-semibold tracking-tight">
                                        $29
                                        <span className="text-muted-foreground text-base font-normal">
                                            {' '}
                                            USD / month per shop
                                        </span>
                                    </p>
                                    <ul className="text-muted-foreground mt-6 space-y-2 text-sm">
                                        <li>
                                            Unlimited customers and submissions
                                        </li>
                                        <li>Unlimited cards and photos</li>
                                        <li>
                                            Digital waivers and PDF invoices
                                        </li>
                                        <li>Expense tracking</li>
                                        <li>Directory listing</li>
                                        <li>
                                            7-day free trial, no card required
                                        </li>
                                    </ul>
                                    {!auth.user ? (
                                        <Button className="mt-8 w-full" asChild>
                                            <Link href={register()}>
                                                Start free trial
                                            </Link>
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        </div>
                    </section>
                </main>

                <footer className="border-t">
                    <div className="text-muted-foreground mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-6 text-sm">
                        <span>CardsmithOS</span>
                        <nav className="flex items-center gap-4">
                            <a
                                href="https://discord.gg/3b2TSqQ2dc"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="hover:underline"
                            >
                                Discord
                            </a>
                            <Link href="/directory" className="hover:underline">
                                Find a repairer
                            </Link>
                            {!auth.user ? (
                                <>
                                    <Link
                                        href={login()}
                                        className="hover:underline"
                                    >
                                        Log in
                                    </Link>
                                    <Link
                                        href={register()}
                                        className="hover:underline"
                                    >
                                        Register
                                    </Link>
                                </>
                            ) : null}
                        </nav>
                    </div>
                </footer>
            </div>
        </>
    );
}
