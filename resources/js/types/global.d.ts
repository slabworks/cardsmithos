import type { Auth } from '@/types/auth';
import type { BillingSummary, Team } from '@/types/teams';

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
            csrfToken: string;
            auth: Auth;
            sidebarOpen: boolean;
            currentTeam: Team | null;
            teams: Team[];
            billing: BillingSummary | null;
            seo: SeoMeta;
            [key: string]: unknown;
        };
    }
}
