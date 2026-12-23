import {
    BellRing,
    CalendarClock,
    Check,
    ChevronDown,
    ClipboardList,
    DraftingCompass,
    Factory,
    FlaskConical,
    Gauge,
    Hourglass,
    LogOut,
    Mail,
    MailCheck,
    Mails,
    Ruler,
    ShieldCheck,
    Store,
    Tags,
    Truck,
    UserRound,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';

import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useAppContext } from '@/context/AppContext';

// `permission`: the item shows only for users who have it.
const homeItems = [
    { title: 'Dashboard', icon: Gauge, path: '/dashboard' },
    // Every email sent to suppliers and everything in the company mailbox.
    { title: 'Email', icon: Mail, path: '/email', permission: 'read-orders' },
];

const marchentizerItems = [
    { title: 'Buying Office', icon: Store, path: '/buying-office', permission: 'read-buying-offices' },
    { title: 'Customer', icon: Users, path: '/customer', permission: 'read-customers' },
    { title: 'Supplier', icon: Truck, path: '/supplier', permission: 'read-suppliers' },
    { title: 'Supplier Category', icon: Tags, path: '/supplier-category', permission: 'read-supplier-categories' },
    // One list with a tab for where each order stands (All, In Progress, Pending Approval, Approved).
    { title: 'Orders', icon: ClipboardList, path: '/order', permission: 'read-orders' },
];

// SMV & CM from IE and their authorization, and CAD's fabric consumption,
// for every order from the day it is created (side by side); the fabric mill
// list an order's sourcing picks from, and how many days IE and CAD have.
const ieTechnicalItems = [
    { title: 'IE Technical', icon: Ruler, path: '/ie-technical', permission: 'read-ie-technical' },
    { title: 'CAD', icon: DraftingCompass, path: '/cad', permission: 'read-cad' },
    { title: 'Fabric Mill', icon: Factory, path: '/fabric-mill', permission: 'read-fabric-mills' },
    { title: 'Deadline', icon: Hourglass, path: '/deadline', permission: 'read-deadlines' },
];

// Dev samples, their submission and approval, for each order.
const sampleItems = [
    { title: 'Sample', icon: FlaskConical, path: '/sample', permission: 'read-samples' },
];

const ApprovalItems = [
    { title: 'Approval Email', icon: MailCheck, path: '/approval-email', permission: 'read-approval-email' },
];

const userAccessItems = [
    { title: 'Users', icon: Users, path: '/users', permission: 'read-users' },
    { title: 'Roles', icon: ShieldCheck, path: '/roles', permission: 'read-roles' },
];

// `superAdminOnly`: the item shows only for Super Admins.
const superAdminItems = [
    { title: 'Scheduler', icon: CalendarClock, path: '/scheduler', superAdminOnly: true },
    // When merchandisers are reminded to fill in their orders' sourcing.
    { title: 'Sourcing Reminders', icon: BellRing, path: '/sourcing-reminders', superAdminOnly: true },
    // The wording of every email the system sends.
    { title: 'Email Templates', icon: Mails, path: '/email-templates', superAdminOnly: true },
];

// Also what the search box lists as pages (see components/search/globalSearch).
export const navSections = [
    { label: 'Home', items: homeItems },
    { label: 'Marchentizer', items: marchentizerItems },
    { label: 'Technical', items: ieTechnicalItems },
    { label: 'Sampling', items: sampleItems },
    { label: 'Approval', items: ApprovalItems },
    { label: 'User Access', items: userAccessItems },
    { label: 'Super Admin', items: superAdminItems },
];

// Tall rounded rows; the current page gets the solid blue pill. When the sidebar
// is collapsed to icons, the smaller padding keeps the 20px icon inside its button.
const menuButtonClass =
    'h-11 gap-4 rounded-lg px-5 text-[15px] text-sidebar-foreground/85 [&>svg]:size-5 group-data-[collapsible=icon]:p-1.5! ' +
    'data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-lg data-[active=true]:shadow-blue-600/30';

const sectionPaddingClass = 'px-4 group-data-[collapsible=icon]:px-2';

// Keep a module highlighted on its nested pages too (e.g. /order/add). If
// item paths ever nest, only the longest match is highlighted.
const navPaths = navSections.flatMap((section) => section.items.map((item) => item.path));
const matchesPath = (pathname, path) => pathname === path || pathname.startsWith(`${path}/`);
const isActivePath = (pathname, path) =>
    matchesPath(pathname, path) &&
    !navPaths.some((other) => other.length > path.length && matchesPath(pathname, other));

function UserAvatar({ user }) {
    const sizeClass = 'size-12 shrink-0 rounded-full ring-2 ring-white/15 group-data-[collapsible=icon]:size-8';

    if (user?.avatar) {
        return <img src={user.avatar} alt="" className={`${sizeClass} object-cover`} />;
    }

    const initials = (user?.name || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');

    return (
        <span className={`${sizeClass} flex items-center justify-center bg-sidebar-primary text-sm font-semibold text-white`}>
            {initials}
        </span>
    );
}

export function AppSidebar(props) {
    const navigate = useNavigate();
    const location = useLocation();
    const { can, user } = useAppContext();
    const [isLoggingOut, setIsLoggingOut] = useState(false);

    const onlyPermitted = (items) =>
        items.filter(
            (item) => (!item.permission || can(item.permission)) && (!item.superAdminOnly || Boolean(user?.is_super_admin)),
        );

    const visibleSections = navSections
        .map((section) => ({ ...section, items: onlyPermitted(section.items) }))
        .filter((section) => section.items.length > 0);

    const roleLabel =
        (user?.roles ?? []).map((role) => role.name).join(', ') || (user?.is_super_admin ? 'Super Admin' : user?.email);

    const openProfile = () => {
        navigate(user?.id ? `/users/${user.id}/edit` : '/users');
    };

    const handleLogout = async () => {
        if (isLoggingOut) {
            return;
        }

        setIsLoggingOut(true);

        try {
            await fetch('/sanctum/csrf-cookie', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            await fetch('/api/logout', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
        } finally {
            setIsLoggingOut(false);
            navigate('/');
        }
    };

    return (
        <Sidebar collapsible="icon" variant="sidebar" className="group-data-[side=left]:border-r-0" {...props}>
            <SidebarHeader className="px-9 pt-7 pb-4 group-data-[collapsible=icon]:px-2 group-data-[collapsible=icon]:pt-4">
                <div className="flex items-center gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-400 to-blue-600 text-white shadow-lg shadow-blue-600/40 group-data-[collapsible=icon]:size-8 group-data-[collapsible=icon]:rounded-lg">
                        <Check className="size-6 group-data-[collapsible=icon]:size-5" strokeWidth={3} />
                    </span>
                    <span className="truncate text-2xl font-bold tracking-tight text-white group-data-[collapsible=icon]:hidden">
                        AVANT
                    </span>
                </div>
            </SidebarHeader>

            <SidebarContent className="scrollbar-hidden gap-1 py-2">
                {visibleSections.map((section) => (
                    <SidebarGroup key={section.label} className={sectionPaddingClass}>
                        <SidebarGroupLabel className="mb-1 px-5 text-xs font-medium uppercase tracking-wider text-sidebar-foreground/60">
                            {section.label}
                        </SidebarGroupLabel>
                        <SidebarGroupContent>
                            <SidebarMenu>
                                {section.items.map((item) => (
                                    <SidebarMenuItem key={item.title}>
                                        <SidebarMenuButton
                                            asChild
                                            tooltip={item.title}
                                            isActive={isActivePath(location.pathname, item.path)}
                                            className={menuButtonClass}
                                        >
                                            <Link to={item.path}>
                                                <item.icon />
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                ))}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter className={`gap-3 pt-2 pb-5 ${sectionPaddingClass}`}>
                <SidebarSeparator className="mx-3 group-data-[collapsible=icon]:mx-1" />

                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            tooltip="Logout"
                            onClick={handleLogout}
                            disabled={isLoggingOut}
                            className={menuButtonClass}
                        >
                            <LogOut />
                            <span>{isLoggingOut ? 'Logging out...' : 'Logout'}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>

                <SidebarSeparator className="mx-3 group-data-[collapsible=icon]:mx-1" />

                <SidebarMenu>
                    <SidebarMenuItem>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <SidebarMenuButton size="lg" className="h-auto gap-3 rounded-xl p-2.5">
                                    <UserAvatar user={user} />
                                    <div className="grid min-w-0 flex-1 text-left leading-tight">
                                        <span className="truncate text-[15px] font-semibold text-white">
                                            {user?.name || 'Unknown User'}
                                        </span>
                                        <span className="truncate text-[13px] text-sidebar-foreground/60">{roleLabel}</span>
                                    </div>
                                    <ChevronDown className="ml-auto text-sidebar-foreground/60" />
                                </SidebarMenuButton>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                side="top"
                                align="start"
                                sideOffset={8}
                                className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                            >
                                <DropdownMenuItem onSelect={openProfile}>
                                    <UserRound />
                                    My profile
                                </DropdownMenuItem>
                                <DropdownMenuItem onSelect={handleLogout} disabled={isLoggingOut}>
                                    <LogOut />
                                    Logout
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}
