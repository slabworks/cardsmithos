import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import {
    sectionTabClassName,
    sectionTabListClassName,
} from '@/components/section-tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as teams } from '@/routes/teams';

const sections = [
    {
        title: 'Profile',
        href: edit(),
    },
    {
        title: 'Security',
        href: editSecurity(),
    },
    {
        title: 'Teams',
        href: teams(),
    },
    {
        title: 'Appearance',
        href: editAppearance(),
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="min-w-0 px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <nav className={sectionTabListClassName} aria-label="Settings">
                {sections.map(({ title, href }) => {
                    const active = isCurrentOrParentUrl(href);

                    return (
                        <Link
                            key={title}
                            href={href}
                            aria-current={active ? 'page' : undefined}
                            className={sectionTabClassName(active)}
                        >
                            {title}
                        </Link>
                    );
                })}
            </nav>
            <section className="mt-6 max-w-xl space-y-12">{children}</section>
        </div>
    );
}
