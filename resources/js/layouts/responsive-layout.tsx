import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, BedDouble, BookOpen, Building2, ClipboardCheck, ClipboardList, FileQuestion, GraduationCap, HeartPulse, Home, Inbox, KeyRound, LayoutGrid, LogOut, MapPin, Mountain, Search, Settings, ShieldCheck, Target, UserCheck, Users, Wrench } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState  } from 'react';
import type {ReactNode} from 'react';
import { AppearanceSwitch } from '@/components/appearance-switch';
import { AppearanceToggleButton } from '@/components/appearance-toggle-button';
import { BottomNav, isFocusedFlow } from '@/components/bottom-nav';
import { CommandPalette } from '@/components/command-palette';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { NotificationBell } from '@/components/notification-bell';
import { OfflineBanner } from '@/components/offline-banner';
import { AdminTableSkeleton, ModuleSkeleton } from '@/components/patterns/skeletons';
import { Drawer, DrawerContent, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarInset,
    SidebarMenu,
    SidebarMenuItem,
    SidebarMenuButton,
    SidebarProvider,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { useAutoHideNav } from '@/hooks/use-auto-hide-nav';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { useNavigating } from '@/hooks/use-navigating';
import { cn } from '@/lib/utils';
import { modules, programsFor } from '@/modules/registry';
import { logout } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import type { Auth } from '@/types';

/**
 * Sidebar view of a module's programs: the four inspection types collapse into
 * one entry for the /sap/inspeksi hub (the quick-action sheet still lists each
 * type), and long labels are shortened to match the admin sidebar.
 */
function sidebarItems(programs: ReturnType<typeof programsFor>) {
    const items: { title: string; href: string; icon: LucideIcon; match?: string }[] = [];
    let inspeksiAdded = false;

    for (const p of programs) {
        if (p.key.startsWith('inspeksi-')) {
            if (!inspeksiAdded) {
                items.push({ title: 'Inspeksi', href: '/sap/inspeksi', icon: ClipboardList, match: '/sap/inspeksi' });
                inspeksiAdded = true;
            }

            continue;
        }

        items.push({ title: p.key === 'observasi' ? 'Observasi' : p.label, href: p.href, icon: p.icon });
    }

    return items;
}

type Props = {
    children: ReactNode;
    title?: string;
    showBack?: boolean;
    backHref?: string;
};

// Admin menu comes from the server (shared prop admin_menu), built from the
// feature catalog in config/admin-features.php and filtered by the admin's
// permissions. Icons are referenced by name; add new ones to ADMIN_ICONS.
const ADMIN_ICONS: Record<string, LucideIcon> = {
    AlertTriangle, BookOpen, Building2, ClipboardCheck, ClipboardList, FileQuestion, GraduationCap,
    HeartPulse, KeyRound, MapPin, ShieldCheck, Target, UserCheck, Users,
};

type AdminMenuItemData = { key: string; title: string; short: string; href: string; icon: string; match: string | null };
type AdminMenuGroupData = { label: string | null; items: AdminMenuItemData[] };

type AdminMenuItem = { key: string; title: string; short: string; href: string; icon: LucideIcon; match?: string };
type AdminMenuGroup = { label?: string; items: AdminMenuItem[] };

function toAdminMenu(groups: AdminMenuGroupData[]): AdminMenuGroup[] {
    return groups.map((g) => ({
        label: g.label ?? undefined,
        items: g.items.map((i) => ({
            ...i,
            icon: ADMIN_ICONS[i.icon] ?? LayoutGrid,
            match: i.match ?? undefined,
        })),
    }));
}

// Bottom-bar accent per feature; anything else uses the info tone.
const SHORTCUT_TONE: Record<string, { activeColor: string; activeBg: string }> = {
    'safety.bugar-selamat': { activeColor: 'text-success', activeBg: 'bg-success-soft' },
    'safety.laporan-bahaya': { activeColor: 'text-destructive', activeBg: 'bg-destructive-soft' },
};

type AdminShortcut = AdminMenuItem & { activeColor: string; activeBg: string; inactiveColor: string };

/** First three menu entries plus Pengguna (kept last) when the admin can open it. */
function adminShortcuts(groups: AdminMenuGroup[]): AdminShortcut[] {
    const items = groups.flatMap((g) => g.items).filter((i, idx, all) => all.findIndex((x) => x.key === i.key) === idx);
    const users = items.find((i) => i.key === 'system.users');
    const picked = users ? [...items.filter((i) => i !== users).slice(0, 3), users] : items.slice(0, 4);

    return picked.map((i) => ({
        ...i,
        ...(SHORTCUT_TONE[i.key] ?? { activeColor: 'text-info', activeBg: 'bg-info-soft' }),
        inactiveColor: 'text-muted-foreground',
    }));
}

function MobileHeader({ title, showBack, backHref, isAdmin }: { title?: string; showBack?: boolean; backHref?: string; isAdmin?: boolean }) {
    return (
        <header data-glass className="sticky top-0 z-10 bg-background/90 pt-[env(safe-area-inset-top)] backdrop-blur supports-[backdrop-filter]:bg-background/70 lg:hidden">
            <div className="mx-auto flex h-14 max-w-lg items-center gap-3 px-4">
                {showBack && backHref ? (
                    <Link
                        href={backHref}
                        aria-label="Kembali"
                        className="-ml-2 flex h-11 w-11 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <svg aria-hidden width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                            <path d="M15 18l-6-6 6-6" />
                        </svg>
                    </Link>
                ) : (
                    <img src="/logo.png" alt="" className="size-8 object-contain" />
                )}
                <div className="flex-1">
                    <span className="text-[15px] font-extrabold leading-tight tracking-tight">{title ?? 'MyWahana'}</span>
                </div>
                {isAdmin && !showBack && (
                    <Link
                        href="/admin"
                        className="rounded-md bg-destructive/10 px-2 py-1 text-xs font-medium text-destructive hover:bg-destructive/20"
                    >
                        Admin
                    </Link>
                )}
                <AppearanceToggleButton />
                <NotificationBell />
            </div>
        </header>
    );
}

/** Expands the desktop "Inspeksi" entry into its four monitors, since the mobile menu has no in-page switcher. */
function adminMenuGroups(groups: AdminMenuGroup[]): AdminMenuGroup[] {
    const inspeksi = [
        { key: 'safety.inspeksi', title: 'Inspeksi Kantor',   short: 'Kantor',   href: '/admin/inspeksi-kantor',   icon: Building2 },
        { key: 'safety.inspeksi', title: 'Inspeksi Tambang',  short: 'Tambang',  href: '/admin/inspeksi-tambang',  icon: Mountain },
        { key: 'safety.inspeksi', title: 'Inspeksi Workshop', short: 'Workshop', href: '/admin/inspeksi-workshop', icon: Wrench },
        { key: 'safety.inspeksi', title: 'Inspeksi Mess',     short: 'Mess',     href: '/admin/inspeksi-mess',     icon: BedDouble },
    ];

    return groups.map((g) => ({
        ...g,
        items: g.items.flatMap((item) => (item.match === '/admin/inspeksi-' ? inspeksi : [item])),
    }));
}

function AdminBottomNav({ url, groups }: { url: string; groups: AdminMenuGroup[] }) {
    const [menuOpen, setMenuOpen] = useState(false);
    const navVisible = useAutoHideNav(url);
    const cleanup = useMobileNavigation();
    const path = url.split('?')[0];

    const isActive = (href: string) =>
        href === '/home' ? path === '/home' || path === '/admin' : path === href || path.startsWith(href + '/');
    const menuGroups = adminMenuGroups(groups);
    const shortcuts = adminShortcuts(groups);
    const isMenuActive = !shortcuts.some((item) => isActive(item.href));
    const slot = (i: number) => (shortcuts[i] ? renderLink(shortcuts[i]) : <span aria-hidden />);

    const rowClass = (active: boolean) =>
        cn('flex min-h-12 items-center gap-3 rounded-md px-3 text-sm font-semibold transition-colors', active ? 'bg-accent-soft text-foreground' : 'text-foreground hover:bg-muted');

    // Same E1 bar as BottomNav: glass, labels always shown, raised round button
    // in the middle — for admins it opens the full menu instead of "Buat".
    const renderLink = (item: AdminShortcut) => {
        const Icon = item.icon;
        const active = isActive(item.href);

        return (
            <Link
                href={item.href}
                aria-current={active ? 'page' : undefined}
                className={cn(
                    'relative flex min-h-11 min-w-11 flex-col items-center justify-center gap-1 rounded-2xl',
                    'transition-transform duration-75 active:scale-[0.92] motion-reduce:transition-none',
                    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
                    active ? 'text-[#141414] dark:text-white' : 'text-[#3A3833] dark:text-[#D9D4C9]',
                )}
            >
                <span className="flex h-[30px] min-w-11 items-center justify-center">
                    <Icon className="size-[22px]" strokeWidth={1.8} aria-hidden />
                </span>
                <span className={cn('text-[11px] leading-none', active ? 'font-bold' : 'font-medium')}>{item.short}</span>
            </Link>
        );
    };

    return (
        <nav
            data-glass
            aria-label="Navigasi admin"
            className={cn(
                'fixed inset-x-3 z-50 mx-auto grid h-[72px] max-w-md grid-cols-5 items-stretch rounded-[28px] px-1 lg:hidden',
                'bottom-[calc(12px+env(safe-area-inset-bottom))]',
                'border border-white/70 bg-white/55 shadow-[0_10px_30px_rgba(20,20,20,0.18)]',
                'backdrop-blur-[18px] backdrop-saturate-[1.4]',
                'dark:border-white/15 dark:bg-[#181816]/55',
                'supports-[not(backdrop-filter:blur(1px))]:bg-white/92 dark:supports-[not(backdrop-filter:blur(1px))]:bg-[#181816]/92',
                'transition-transform duration-300 ease-[cubic-bezier(0.2,0,0,1)] motion-reduce:transition-none',
                navVisible ? 'translate-y-0' : 'translate-y-[calc(100%+3rem)]',
            )}
        >
            {slot(0)}
            {slot(1)}
            <div className="flex items-start justify-center">
                <button
                    type="button"
                    onClick={(event) => {
                        // Lepas fokus dulu: sheet menyembunyikan halaman (aria-hidden) saat terbuka.
                        event.currentTarget.blur();
                        setMenuOpen(true);
                    }}
                    aria-label="Semua menu admin"
                    aria-haspopup="dialog"
                    aria-current={isMenuActive ? 'page' : undefined}
                    className={cn(
                        '-mt-[13px] flex size-[60px] items-center justify-center rounded-full',
                        'bg-[#141414] text-accent dark:bg-accent dark:text-[#141414]',
                        'shadow-[0_0_0_5px_rgba(255,255,255,0.75),0_10px_24px_rgba(20,20,20,0.28)]',
                        'dark:shadow-[0_0_0_5px_rgba(255,255,255,0.18),0_10px_24px_rgba(20,20,20,0.28)]',
                        'transition-transform duration-75 active:scale-[0.92] motion-reduce:transition-none',
                        'focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent',
                    )}
                >
                    <LayoutGrid className="size-[24px]" strokeWidth={2} aria-hidden />
                </button>
            </div>
            {slot(2)}
            {slot(3)}

            <Drawer open={menuOpen} onOpenChange={setMenuOpen}>
                <DrawerContent>
                    <DrawerHeader className="pb-2">
                        <DrawerTitle className="text-left text-xl font-extrabold">Menu admin</DrawerTitle>
                    </DrawerHeader>
                    <div className="flex flex-col gap-4 overflow-y-auto px-4 pb-6">
                        {menuGroups.map((group, gi) => (
                            <div key={group.label ?? gi} className="flex flex-col gap-0.5">
                                {group.label && (
                                    <p className="px-3 pb-1 text-[11px] font-bold tracking-[0.12em] text-muted-foreground uppercase">{group.label}</p>
                                )}
                                {group.items.map((item) => {
                                    const Icon = item.icon;
                                    const active = isActive(item.href);

                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            aria-current={active ? 'page' : undefined}
                                            onClick={() => setMenuOpen(false)}
                                            className={rowClass(active)}
                                        >
                                            <Icon size={20} strokeWidth={active ? 2.2 : 1.75} className="shrink-0" />
                                            {item.title}
                                        </Link>
                                    );
                                })}
                            </div>
                        ))}
                        <div className="flex flex-col gap-0.5">
                            <p className="px-3 pb-1 text-[11px] font-bold tracking-[0.12em] text-muted-foreground uppercase">Akun</p>
                            <Link
                                href={editProfile()}
                                onClick={() => {
                                    cleanup();
                                    setMenuOpen(false);
                                }}
                                className={rowClass(path.startsWith('/settings'))}
                            >
                                <Settings size={20} strokeWidth={1.75} className="shrink-0" />
                                Profil &amp; pengaturan
                            </Link>
                            <Link
                                href={logout()}
                                as="button"
                                onClick={() => {
                                    cleanup();
                                    router.flushAll();
                                }}
                                className={cn(rowClass(false), 'w-full text-destructive hover:bg-destructive-soft')}
                            >
                                <LogOut size={20} strokeWidth={1.75} className="shrink-0" />
                                Keluar
                            </Link>
                        </div>
                    </div>
                </DrawerContent>
            </Drawer>
        </nav>
    );
}

export default function ResponsiveLayout({ children, title, showBack, backHref }: Props) {
    const { url } = usePage();
    const { auth, sidebarOpen } = usePage<{
        auth: Auth;
        sidebarOpen?: boolean;
    }>().props;

    const dashboardUrl = '/home';

    const isAdmin = auth?.user?.is_admin === true;
    const participationLevel = (auth?.user as { participation_level?: string })?.participation_level ?? '';
    const immersive = !isAdmin && (url === '/home' || url.startsWith('/home?'));
    const inboxCount = (usePage<{ inbox_count?: number }>().props.inbox_count ?? 0);
    const navigatingTo = useNavigating();
    const [searchOpen, setSearchOpen] = useState(false);

    const { admin_menu } = usePage<{ admin_menu?: AdminMenuGroupData[] }>().props;
    const adminMenu = toAdminMenu(admin_menu ?? []);
    const mainNavGroups = isAdmin
        ? adminMenu
        : [
            { items: [
                { title: 'Beranda', href: dashboardUrl, icon: Home },
                { title: 'Modul', href: '/modules', icon: LayoutGrid },
                { title: 'Inbox', href: '/inbox', icon: Inbox, badge: inboxCount > 0 ? inboxCount : undefined },
            ]},
            ...modules
                .filter((m) => m.status === 'active')
                .map((m) => ({
                    label: m.label,
                    items: sidebarItems(programsFor(m, participationLevel)),
                })),
          ];

    return (
        <SidebarProvider defaultOpen={sidebarOpen ?? true}>
            {/* ── Desktop sidebar (hidden on mobile) ── */}
            <Sidebar collapsible="icon" className="hidden border-r border-border lg:flex">
                <SidebarHeader className="px-3.5 pt-5 pb-2 group-data-[collapsible=icon]:px-3">
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                size="lg"
                                asChild
                                className="gap-2.5 rounded-[12px] px-2 hover:bg-background group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0!"
                                tooltip={{ children: 'MyWahana' }}
                            >
                                <Link href={dashboardUrl} prefetch="mount">
                                    <img src="/logo.png" alt="Logo PT.WBK" className="size-8 shrink-0 object-contain" />
                                    <span className="flex min-w-0 flex-col group-data-[collapsible=icon]:hidden">
                                        <span className="text-base font-extrabold tracking-[-0.01em]">MyWahana</span>
                                        <span className="truncate text-[11px] font-normal text-muted-foreground">Your Digital Assistance</span>
                                    </span>
                                    {isAdmin && (
                                        <span className="ml-auto shrink-0 rounded-full bg-primary px-[7px] py-[3px] text-[10px] font-bold text-accent group-data-[collapsible=icon]:hidden dark:text-primary-foreground">
                                            ADMIN
                                        </span>
                                    )}
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>

                <SidebarContent className="gap-0 px-3.5 pb-4 group-data-[collapsible=icon]:px-3">
                    <NavMain groups={mainNavGroups} />
                </SidebarContent>

                <SidebarFooter className="gap-3 px-3.5 pt-6 pb-5 group-data-[collapsible=icon]:px-3">
                    <div className="flex items-center gap-1 group-data-[collapsible=icon]:flex-col">
                        <AppearanceSwitch compact className="mr-auto group-data-[collapsible=icon]:hidden" />
                        {!isAdmin && (
                            <button
                                type="button"
                                onClick={() => setSearchOpen(true)}
                                aria-label="Cari (Ctrl K)"
                                title="Cari (Ctrl K)"
                                className="flex size-9 items-center justify-center rounded-full text-foreground transition-colors outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <Search className="size-[18px]" strokeWidth={1.8} />
                            </button>
                        )}
                        <NotificationBell side="right" />
                        <SidebarTrigger className="size-9 rounded-full" />
                    </div>
                    <NavUser />
                </SidebarFooter>
            </Sidebar>

            {/* ── Main content area ── */}
            <SidebarInset>
                <OfflineBanner />

                {/* Mobile header — Beranda draws its own hero instead */}
                {!immersive && <MobileHeader
                    title={title}
                    showBack={showBack}
                    backHref={backHref}
                    isAdmin={auth?.user?.is_admin}
                />}

                {/* Page content */}
                <main className={cn('min-w-0 flex-1 px-4 py-4 lg:p-6 lg:pb-6', !isAdmin && isFocusedFlow(url) ? 'pb-0' : 'pb-[calc(6rem+env(safe-area-inset-bottom))]')}>
                    {/* Mobile: constrain to phone-width; Desktop: full width */}
                    <div className="mx-auto w-full min-w-0 max-w-lg lg:max-w-none">
                        {navigatingTo ? (
                            isAdmin &&
                            (navigatingTo.startsWith('/admin') ||
                                navigatingTo === '/home') ? (
                                <AdminTableSkeleton />
                            ) : (
                                <ModuleSkeleton />
                            )
                        ) : (
                            children
                        )}
                    </div>
                </main>

                {/* Mobile bottom nav */}
                {isAdmin ? (
                    <AdminBottomNav url={url} groups={adminMenu} />
                ) : (
                    <>
                        <BottomNav />
                        <CommandPalette open={searchOpen} onOpenChange={setSearchOpen} />
                    </>
                )}
            </SidebarInset>
        </SidebarProvider>
    );
}
