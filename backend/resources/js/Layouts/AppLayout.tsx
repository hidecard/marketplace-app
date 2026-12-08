import { Link, usePage } from '@inertiajs/react';
import type { ComponentType, PropsWithChildren } from 'react';
import { useMemo, useState } from 'react';
import {
    ArrowRightLeft, BarChart3, Bell, Boxes, FileText, FolderTree, Globe, HelpCircle, Home, Heart,
    LayoutDashboard, Menu, MessageCircle, Package, Receipt, Search, Settings, ShieldCheck, ShoppingBag, ShoppingCart,
    Store, Star, User, Users, X, DollarSign,
} from 'lucide-react';
import type { SharedProps } from '../types';
import { t, useLocale, type I18nKey } from '../lib/i18n';

type NavItem = readonly [string, I18nKey, ComponentType<{ size?: number }>];

const marketplaceItems: readonly NavItem[] = [
    ['/', 'home', Home], ['/dashboard', 'dashboard', LayoutDashboard], ['/categories', 'categories', FolderTree], ['/shops', 'shops', Store],
    ['/products', 'search', Search], ['/sell', 'sellItem', Store], ['/offers', 'offers', FileText],
    ['/favorites', 'favorites', Heart], ['/orders', 'myOrders', ShoppingBag], ['/reviews', 'reviews', Star], ['/chats', 'messages', MessageCircle],
    ['/help', 'help', HelpCircle], ['/profile', 'profile', User],
];

const businessItems: readonly NavItem[] = [
    ['/seller', 'dashboard', Store], ['/seller/pos', 'pos', DollarSign], ['/seller/products', 'products', Package],
    ['/seller/inventory', 'inventory', Boxes], ['/seller/inventory/movements', 'inventoryMovements', ArrowRightLeft], ['/seller/orders', 'customerOrders', ShoppingBag], ['/seller/expenses', 'expenses', Receipt],
    ['/seller/customers', 'customers', Users], ['/seller/analytics', 'analytics', BarChart3], ['/seller/reports', 'reportsAndPL', FileText], ['/seller/offers', 'offers', FileText],
    ['/seller/verification', 'verification', ShieldCheck], ['/seller/settings', 'settings', Settings],
];

export default function AppLayout({ children }: PropsWithChildren) {
    const { auth, shop, cart_count = 0, unread_notifications = 0 } = usePage<SharedProps>().props;
    const user = auth.user;
    const [sidebarOpen, setSidebarOpen] = useState(false);
    const [language, setLanguage] = useLocale();
    const path = typeof window === 'undefined' ? '/' : window.location.pathname;
    const isBusiness = path.startsWith('/seller');
    const items = isBusiness ? businessItems : marketplaceItems;
    const businessHref = shop?.verification_status === 'approved' && shop.verified
        ? '/seller'
        : shop
            ? '/seller/verification'
            : '/seller/shop/create';
    const active = (href: string) => href === '/' ? path === '/' : path === href || path.startsWith(`${href}/`);
    const title = useMemo(() => isBusiness ? t(language, 'shopHub') : t(language, 'marketplace'), [isBusiness, language]);
    const closeSidebar = () => setSidebarOpen(false);
    const mobileItems: readonly NavItem[] = isBusiness
        ? [['/seller', 'dashboard', Store], ['/seller/orders', 'customerOrders', ShoppingBag], ['/seller/pos', 'pos', DollarSign], ['/seller/products', 'products', Package], ['/seller/settings', 'settings', Settings]]
        : [['/', 'home', Home], ['/products', 'search', Search], ['/cart', 'cart', ShoppingBag], ['/chats', 'messages', MessageCircle], ['/profile', 'profile', User]];

    return <div className="min-h-screen bg-gray-50 text-gray-900">
        {sidebarOpen && <button aria-label={t(language, 'closeNavigation')} onClick={closeSidebar} className="fixed inset-0 z-40 bg-black/50 lg:hidden" />}
        <aside className={`fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-gray-200 bg-white transition-transform duration-200 lg:translate-x-0 ${sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'}`}>
            <div className="border-b border-gray-200 p-4">
                <div className="flex items-center justify-between gap-3">
                    <Link href={isBusiness ? '/seller' : '/'} onClick={closeSidebar} className="flex min-w-0 items-center gap-2">
                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary-600 text-white"><Store size={24} /></span>
                        <span className="min-w-0"><strong className="block truncate text-lg leading-tight text-gray-900">{title}</strong><small className="font-medium text-gray-500">{isBusiness ? t(language, 'businessMode') : t(language, 'shoppingMode')}</small></span>
                    </Link>
                    <button onClick={() => setLanguage(language === 'my' ? 'en' : 'my')} className="flex shrink-0 items-center gap-1 rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-semibold text-gray-700" title={t(language, 'switchLanguage')}><Globe size={13} className="text-primary-600" />{language === 'my' ? 'မြန်မာ' : 'EN'}</button>
                </div>
                {user && <Link href={isBusiness ? '/' : businessHref} onClick={closeSidebar} className="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-primary-200 bg-primary-50 px-3 py-2 text-xs font-semibold text-primary-700 hover:bg-primary-100"><ArrowRightLeft size={15} />{isBusiness ? t(language, 'switchToMarketplace') : t(language, 'openShop')}</Link>}
            </div>
            <nav className="flex-1 space-y-1 overflow-y-auto p-4">
                <p className="px-4 py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">{isBusiness ? t(language, 'sellerTools') : t(language, 'marketplace')}</p>
                {items.map(([href, label, Icon]) => <Link key={href} href={href} onClick={closeSidebar} className={`flex items-center gap-3 rounded-lg px-4 py-3 transition-colors ${active(href) ? 'bg-primary-50 text-primary-700' : 'text-gray-700 hover:bg-gray-100'}`}><Icon size={20} /><span className="font-medium">{t(language, label)}</span></Link>)}
            </nav>
        </aside>
        <div className="flex min-h-screen min-w-0 flex-col lg:ml-72">
            <header className="sticky top-0 z-30 border-b border-gray-200 bg-white/95 backdrop-blur">
                <div className="flex h-14 items-center justify-between gap-3 px-3 sm:px-6">
                    <div className="flex min-w-0 items-center gap-2"><button onClick={() => setSidebarOpen(true)} className="-ml-1 flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2.5 hover:bg-gray-100 lg:hidden" aria-label={t(language, 'openNavigation')}><Menu size={22} /></button><h1 className="truncate text-base font-semibold text-gray-900 sm:text-lg">{isBusiness ? t(language, 'businessMode') : (path === '/' ? title : t(language, 'marketplace'))}</h1></div>
                    <div className="flex shrink-0 items-center gap-0.5 sm:gap-2"><Link href="/products" className="flex min-h-11 min-w-11 items-center justify-center rounded-full p-2.5 hover:bg-gray-100" aria-label={t(language, 'search')}><Search size={20} /></Link><Link href="/notifications" className="relative flex min-h-11 min-w-11 items-center justify-center rounded-full p-2.5 hover:bg-gray-100" aria-label={t(language, 'notifications')}><Bell size={20} />{unread_notifications > 0 && <span className="absolute right-1 top-1 h-2 w-2 rounded-full bg-red-500" />}</Link><Link href="/cart" className="relative flex min-h-11 min-w-11 items-center justify-center rounded-full p-2.5 hover:bg-gray-100" aria-label={`${t(language, 'cart')}${cart_count ? ` (${cart_count})` : ''}`}><ShoppingCart size={20} />{cart_count > 0 && <span className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary-600 px-1 text-[10px] font-bold text-white">{cart_count > 99 ? '99+' : cart_count}</span>}</Link>{user ? <Link href="/profile" className="hidden max-w-40 truncate rounded-full bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-700 sm:block">{user.name}</Link> : <Link href="/login" className="rounded-full bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-700">{t(language, 'signIn')}</Link>}</div>
                </div>
            </header>
            <main className="min-w-0 flex-1 pb-mobile-nav lg:pb-6">{children}</main>
            <footer className="border-t border-gray-200 bg-white px-4 py-8 pb-mobile-nav sm:px-6 lg:pb-8">
                <div className="mx-auto flex max-w-7xl flex-col gap-6 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <Link href="/" className="flex items-center gap-2"><span className="flex h-9 w-9 items-center justify-center rounded-lg bg-primary-600 text-white"><Store size={20} /></span><strong className="text-lg text-gray-900">Easy Zay Mm</strong></Link>
                        <p className="mt-3 max-w-xs text-sm text-gray-500">{t(language, 'marketplace')}</p>
                    </div>
                    <nav className="flex flex-wrap gap-x-6 gap-y-3 text-sm font-medium text-gray-600" aria-label={t(language, 'marketplace')}>
                        <Link href="/" className="hover:text-primary-600">{t(language, 'home')}</Link>
                        <Link href="/categories" className="hover:text-primary-600">{t(language, 'categories')}</Link>
                        <Link href="/shops" className="hover:text-primary-600">{t(language, 'shops')}</Link>
                        <Link href="/products" className="hover:text-primary-600">{t(language, 'search')}</Link>
                        <Link href="/sell" className="hover:text-primary-600">{t(language, 'sellItem')}</Link>
                        <Link href="/help" className="hover:text-primary-600">{t(language, 'help')}</Link>
                    </nav>
                </div>
                <p className="mx-auto mt-6 max-w-7xl border-t border-gray-100 pt-4 text-xs text-gray-400">© {new Date().getFullYear()} Easy Zay Mm · {t(language, 'allRightsReserved')}</p>
            </footer>
        </div>
        <nav className="fixed bottom-0 left-0 right-0 z-40 border-t border-gray-200 bg-white/95 shadow-[0_-2px_10px_rgba(0,0,0,0.05)] backdrop-blur lg:hidden safe-area-bottom"><div className="mx-auto flex h-16 max-w-lg items-center justify-around">{mobileItems.map(([href, label, Icon]) => <Link key={href} href={href} className={`relative flex h-full min-w-0 flex-1 flex-col items-center justify-center ${active(href) ? 'text-primary-600' : 'text-gray-400'}`}><Icon size={21} />{href === '/cart' && cart_count > 0 && <span className="absolute left-1/2 top-2 ml-2 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-primary-600 px-0.5 text-[9px] font-bold text-white">{cart_count > 9 ? '9+' : cart_count}</span>}{href === '/chats' && unread_notifications > 0 && <span className="absolute left-1/2 top-2 ml-2 h-2 w-2 rounded-full bg-red-500" />}<span className="mt-1 truncate px-1 text-[11px]">{t(language, label)}</span></Link>)}</div></nav>
    </div>;
}
