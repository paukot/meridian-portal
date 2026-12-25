import type { UserRole } from '@/types/inertia';

export const roleLabels: Record<UserRole, string> = {
    buyer: 'Buyer',
    vendor_manager: 'Vendor Manager',
    finance_admin: 'Finance Admin',
};
