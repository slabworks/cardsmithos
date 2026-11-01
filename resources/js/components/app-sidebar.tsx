import { Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    Layers,
    Compass,
    CreditCard,
    FileSignature,
    FileText,
    LayoutGrid,
    ListTodo,
    MessageCircle,
    Package,
    Receipt,
    Store,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { TeamSwitcher } from '@/components/team-switcher';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { show as billing } from '@/routes/billing';
import { index as cards } from '@/routes/cards';
import { index as customers } from '@/routes/customers';
import { index as directory } from '@/routes/directory';
import { index as inquiries } from '@/routes/inquiries';
import { index as expenses } from '@/routes/expenses';
import { index as estimates } from '@/routes/estimates';
import { index as payments } from '@/routes/payments';
import { index as todos } from '@/routes/todos';
import { edit as shop } from '@/routes/shop';
import { index as submissions } from '@/routes/submissions';
import { index as waivers } from '@/routes/waivers';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const page = usePage();
    const slug = page.props.currentTeam?.slug;
    const dashboardUrl = slug ? dashboard(slug) : '/';

    const mainNavItems: NavItem[] = slug
        ? [
              { title: 'Dashboard', href: dashboard(slug), icon: LayoutGrid },
              { title: 'Submissions', href: submissions(slug), icon: Package },
              { title: 'Cards', href: cards(slug), icon: Layers },
              {
                  title: 'Inquiries',
                  href: inquiries(slug),
                  icon: MessageCircle,
              },
              { title: 'Customers', href: customers(slug), icon: Users },
              { title: 'Waivers', href: waivers(slug), icon: FileSignature },
              { title: 'Estimates', href: estimates(slug), icon: FileText },
              { title: 'Payments', href: payments(slug), icon: Banknote },
              { title: 'Expenses', href: expenses(slug), icon: Receipt },
              { title: 'To-dos', href: todos(slug), icon: ListTodo },
              { title: 'Shop profile', href: shop(slug), icon: Store },
              { title: 'Billing', href: billing(slug), icon: CreditCard },
          ]
        : [{ title: 'Dashboard', href: dashboardUrl, icon: LayoutGrid }];

    const footerNavItems: NavItem[] = [
        {
            title: 'Discord',
            href: 'https://discord.gg/3b2TSqQ2dc',
            icon: MessageCircle,
        },
        {
            title: 'Public directory',
            href: directory(),
            icon: Compass,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboardUrl} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <TeamSwitcher />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
