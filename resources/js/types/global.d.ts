import type { Auth } from '@/types/auth';
import type { Team } from '@/types/teams';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

export type SeoMeta = {
    title: string;
    siteName: string;
    description: string;
    canonical: string;
    robots: string;
    ogType: string;
    image: string;
    imageType: string;
    imageWidth: number;
    imageHeight: number;
    imageAlt: string;
    keywords: string | null;
    jsonLd: string | null;
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            discordInviteUrl: string;
            inquiriesEnabled: boolean;
            todosEnabled: boolean;
            csrfToken: string;
            auth: Auth;
            sidebarOpen: boolean;
            workspaceBrand?: { name: string; logoUrl: string | null } | null;
            currentTeam: Team | null;
            teams: Team[];
            seo: SeoMeta;
            [key: string]: unknown;
        };
    }
}
