import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { useState } from 'react';
import { BarChart3, Bell, ChevronLeft, ChevronRight, FileCheck, Flag, FolderTree, Globe, Image, LayoutDashboard, LogOut, Menu, Package, Settings, ShoppingBag, Store, Tag, Truck, Users, X } from 'lucide-react';
import type { SharedProps } from '../types';
import { t, useLocale, type I18nKey } from '../lib/i18n';

const items = [['/admin', 'dashboard', LayoutDashboard], ['/admin/users', 'users', Users], ['/admin/shops', 'shops', Store], ['/admin/products', 'products', Package], ['/admin/categories', 'categories', FolderTree], ['/admin/orders', 'orders', ShoppingBag], ['/admin/verifications', 'verifications', FileCheck], ['/admin/reports', 'reports', Flag], ['/admin/coupons', 'coupons', Tag], ['/admin/delivery-fees', 'deliveryFees', Truck], ['/admin/banners', 'banners', Image], ['/admin/settings', 'settings', Settings]] as const satisfies readonly (readonly [string, I18nKey, typeof LayoutDashboard])[];

export default function AdminLayout({ children, title }: PropsWithChildren<{ title: string }>) {
    const { auth, unread_notifications = 0 } = usePage<SharedProps>().props;
    const [locale, setLocale] = useLocale();
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const path = typeof window === 'undefined' ? '/admin' : window.location.pathname;
    const active = (href: string) => href === '/admin' ? path === href : path === href || path.startsWith(`${href}/`);
    return <div className="min-h-screen bg-gray-100 text-gray-900">
        {mobileOpen && <button aria-label={t(locale, 'closeAdminNavigation')} onClick={() => setMobileOpen(false)} className="fixed inset-0 z-40 bg-gray-900/50 lg:hidden" />}
        <aside className={`fixed inset-y-0 left-0 z-50 bg-gray-900 text-white transition-all duration-200 ${collapsed ? 'w-16' : 'w-64'} ${mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'}`}>
            <div className="flex h-16 items-center justify-between border-b border-gray-800 px-3 sm:px-4">{!collapsed && <span className="truncate text-lg font-bold">{t(locale, 'adminPanel')}</span>}<button onClick={() => setCollapsed(!collapsed)} className="hidden rounded-lg p-2 text-gray-300 hover:bg-gray-800 lg:block" aria-label={t(locale, 'toggleSidebar')}>{collapsed ? <ChevronRight size={20} /> : <ChevronLeft size={20} />}</button><button onClick={() => setMobileOpen(false)} className="rounded-lg p-2 text-gray-300 hover:bg-gray-800 lg:hidden" aria-label={t(locale, 'closeSidebar')}><X size={20} /></button></div>
            <nav className="max-h-[calc(100vh-4rem)] space-y-1 overflow-y-auto p-2">{items.map(([href, label, Icon]) => <Link key={href} href={href} onClick={() => setMobileOpen(false)} title={collapsed ? t(locale, label) : undefined} className={`flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition-colors ${active(href) ? 'bg-primary-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'}`}><Icon size={20} />{!collapsed && <span className="truncate">{t(locale, label)}</span>}</Link>)}</nav>
        </aside>
        <div className={`min-h-screen transition-all duration-200 ${collapsed ? 'lg:ml-16' : 'lg:ml-64'}`}>
            <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-gray-200 bg-white px-3 sm:px-6"><div className="flex min-w-0 items-center gap-2 sm:gap-3"><button onClick={() => setMobileOpen(true)} className="rounded-lg p-2 hover:bg-gray-100 lg:hidden" aria-label={t(locale, 'openAdminNavigation')}><Menu size={22} /></button><h1 className="truncate text-lg font-semibold text-gray-900 sm:text-xl">{title}</h1></div><div className="flex shrink-0 items-center gap-1 sm:gap-3"><button onClick={() => setLocale(locale === 'my' ? 'en' : 'my')} className="flex items-center gap-1 rounded-lg border border-gray-200 px-2 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100" title={t(locale, 'switchLanguage')}><Globe size={14} className="text-primary-600" />{locale === 'my' ? 'မြန်မာ' : 'EN'}</button><Link href="/notifications" aria-label={t(locale, 'notifications')} className="relative flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2.5 text-gray-600 hover:bg-gray-100"><Bell size={20} />{unread_notifications > 0 && <span className="absolute right-1 top-1 h-2 w-2 rounded-full bg-red-500" />}</Link><div className="hidden max-w-52 text-right sm:block"><p className="truncate text-sm font-medium text-gray-900">{auth.user?.name || 'Admin'}</p><p className="truncate text-xs text-gray-500">{auth.user?.email}</p></div><Link href="/logout" method="post" as="button" className="rounded-lg p-2 text-gray-600 hover:bg-gray-100" aria-label={t(locale, 'logOut')}><LogOut size={20} /></Link></div></header><main className="min-w-0 p-4 sm:p-6 lg:p-8">{children}</main>
            <footer className="border-t border-gray-200 bg-white px-4 py-6 sm:px-6 lg:px-8"><p className="text-xs text-gray-400">© {new Date().getFullYear()} Easy Zay Mm · {t(locale, 'allRightsReserved')}</p></footer>
        </div>
    </div>;
}
