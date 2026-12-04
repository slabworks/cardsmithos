import { createInertiaApp, router } from '@inertiajs/react';
import DocumentMeta from '@/components/document-meta';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PublicLayout from '@/layouts/public-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'CardsmithOS';

if (typeof window !== 'undefined') {
    router.on('beforeUpdate', ({ detail: { page } }) => {
        if (page.clearHistory) {
            // Inertia clears encrypted history separately from pending and cached visits.
            router.cancelAll({ sync: false });
            router.flushAll();
        }
    });
}

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return DocumentMeta;
            case name.startsWith('auth/'):
                return [DocumentMeta, AuthLayout];
            case name.startsWith('repair-bible/'):
            case name.startsWith('directory/'):
            case name.startsWith('waiver/'):
            case name.startsWith('inquiry/'):
            case name.startsWith('portal/'):
                return [DocumentMeta, PublicLayout];
            case name.startsWith('settings/'):
            case name.startsWith('teams/'):
                return [DocumentMeta, AppLayout, SettingsLayout];
            default:
                return [DocumentMeta, AppLayout];
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
