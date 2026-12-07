import { PageProps as InertiaPageProps } from '@inertiajs/core';

export type Role = 'user' | 'seller' | 'admin';
export type AccountStatus = 'active' | 'suspended' | 'banned';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: Role;
    status: AccountStatus;
    phone_number?: string | null;
    phone_verified?: boolean;
}

export interface SharedShop {
    id: number;
    name: string;
    slug: string;
    verified: boolean;
    verification_status: 'pending' | 'approved' | 'rejected';
    rejection_note?: string | null;
}

export interface SharedProps extends InertiaPageProps {
    auth: { user: AuthUser | null };
    shop?: SharedShop | null;
    cart_count?: number;
    unread_notifications?: number;
    flash?: { success?: string; error?: string; otp_challenge_id?: number; otp_code?: string };
    errors: Record<string, string>;
}

declare module '@inertiajs/core' {
    // Shared props are optional members of PageProps: every Inertia page
    // receives them at runtime, but a page's own Props type only declares
    // its page-specific props. Extending SharedProps here would force
    // every page to redeclare auth/errors to satisfy usePage<T>. The
    // shared `shop` prop is intentionally left out: several pages pass a
    // page-specific `shop` prop with a different shape, which would
    // collide with SharedShop.
    interface PageProps {
        auth?: { user: AuthUser | null };
        cart_count?: number;
        unread_notifications?: number;
        flash?: { success?: string; error?: string; otp_challenge_id?: number; otp_code?: string };
        errors?: Record<string, string>;
    }
}
