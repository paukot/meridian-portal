import type { PortalNotification, StockShortage } from '@/types/domain';

export type UserRole = 'buyer' | 'vendor_manager' | 'finance_admin';

export interface TenantSummary {
    id: number;
    name: string;
    currency: string;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    company: TenantSummary | null;
    vendor: TenantSummary | null;
}

export interface DemoPersona {
    slug: 'buyer_a' | 'buyer_b' | 'vendor_manager' | 'finance_admin';
    label: string;
    role: UserRole;
    email: string;
    summary: string;
}

/** Props every page receives. Mirrors HandleInertiaRequests::share(). */
export interface SharedProps {
    auth: { user: AuthUser | null };
    flash: {
        success: string | null;
        error: string | null;
        warning: string | null;
        shortages: StockShortage[];
    };
    notifications: { unreadCount: number };
    /** Only present after the bell asked for it. */
    latestNotifications?: PortalNotification[];
    demo: {
        enabled: boolean;
        resetEnabled: boolean;
        resetAtUtc: string | null;
        personas: DemoPersona[];
    };
}
