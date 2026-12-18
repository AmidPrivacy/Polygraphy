import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    LayoutGrid,
    LayoutTemplate,
    ShoppingBag,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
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
import { metrics } from '@/routes/admin';
import { index as orders } from '@/routes/admin/orders';
import { index as templates } from '@/routes/admin/templates';
import { index as users } from '@/routes/admin/users';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Panel',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const adminNavItems: NavItem[] = [
    { title: 'Sifarişlər', href: orders(), icon: ShoppingBag },
    { title: 'Şablonlar', href: templates(), icon: LayoutTemplate },
    { title: 'Göstəricilər', href: metrics(), icon: BarChart3 },
    { title: 'İstifadəçilər', href: users(), icon: Users },
];


export function AppSidebar() {
    const { auth } = usePage().props;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
                {auth.user?.is_admin && (
                    <NavMain items={adminNavItems} label="Mətbəə" />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
