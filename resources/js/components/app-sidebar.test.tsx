import { App } from '@inertiajs/react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import { AppSidebar } from './app-sidebar';

const team = {
    id: 1,
    name: 'Repair Bench',
    slug: 'repair-bench',
    isPersonal: true,
};

test.each([
    { inquiries: false, todos: false },
    { inquiries: true, todos: false },
    { inquiries: false, todos: true },
    { inquiries: true, todos: true },
])(
    'shop navigation when inquiries=$inquiries and to-dos=$todos',
    ({ inquiries, todos }) => {
        const html = renderToStaticMarkup(
            <App
                initialComponent={() => (
                    <TooltipProvider>
                        <SidebarProvider>
                            <AppSidebar />
                        </SidebarProvider>
                    </TooltipProvider>
                )}
                initialPage={{
                    component: 'dashboard',
                    props: {
                        errors: {},
                        currentTeam: team,
                        teams: [team],
                        workspaceBrand: {
                            name: 'Oak Cards',
                            logoUrl: '/shop-logos/oak',
                        },
                        inquiriesEnabled: inquiries,
                        todosEnabled: todos,
                        discordInviteUrl: 'https://example.test/community',
                        auth: {
                            user: {
                                id: 1,
                                name: 'Jordan Lee',
                                email: 'owner@example.test',
                                email_verified_at: '2026-12-01',
                                created_at: '2026-12-01',
                                updated_at: '2026-12-01',
                            },
                        },
                    },
                    url: '/repair-bench/dashboard',
                    version: null,
                    flash: {},
                    rememberedState: {},
                    rescuedProps: [],
                }}
            />,
        );

        expect(html).toContain('src="/shop-logos/oak"');
        expect(html).toContain('Oak Cards');
        expect(html.includes('href="/repair-bench/inquiries"')).toBe(inquiries);
        expect(html.includes('href="/repair-bench/todos"')).toBe(todos);
        expect(html).toContain('href="/repair-bench/submissions"');
        expect(html).toContain('href="/repair-bench/estimates"');
        expect(html).toContain('href="/repair-bench/waivers"');
        expect(html).toContain('href="/repair-bench/payments"');
    },
);
