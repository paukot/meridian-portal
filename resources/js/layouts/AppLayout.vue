<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Bell,
    Building2,
    CreditCard,
    FileText,
    FileUp,
    LayoutDashboard,
    LogOut,
    Package,
    Receipt,
    ScrollText,
    ShoppingCart,
    Store,
    Tags,
    Truck,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import DemoBanner from '@/components/DemoBanner.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import NotificationBell from '@/components/NotificationBell.vue';
import { roleLabels } from '@/composables/roles';
import { catalog, checkout, dashboard, logout } from '@/routes';
import { auditLogs } from '@/routes/admin';
import { index as companies } from '@/routes/admin/companies';
import { index as users } from '@/routes/admin/users';
import { index as vendors } from '@/routes/admin/vendors';
import { index as bulkImports } from '@/routes/bulk-imports';
import { index as invoices } from '@/routes/invoices';
import { index as notifications } from '@/routes/notifications';
import { index as orders } from '@/routes/orders';
import { index as quotes } from '@/routes/quotes';
import { index as priceLists } from '@/routes/vendor/price-lists';
import { index as products } from '@/routes/vendor/products';
import type { UserRole } from '@/types/inertia';

interface NavigationItem {
    label: string;
    href: string;
    icon: Component;
    roles: UserRole[];
    /** Opens in a new tab because the page is not part of this app. */
    external?: boolean;
}

/** Each phase adds its own links here once the pages exist. */
const navigation: NavigationItem[] = [
    {
        label: 'Dashboard',
        href: dashboard.url(),
        icon: LayoutDashboard,
        roles: ['buyer', 'vendor_manager', 'finance_admin'],
    },
    {
        label: 'Catalog',
        href: catalog.url(),
        icon: ShoppingCart,
        roles: ['buyer', 'vendor_manager'],
    },
    {
        label: 'Quotes',
        href: quotes.url(),
        icon: FileText,
        roles: ['buyer', 'vendor_manager', 'finance_admin'],
    },
    {
        label: 'Checkout',
        href: checkout.url(),
        icon: CreditCard,
        roles: ['buyer'],
    },
    {
        label: 'Orders',
        href: orders.url(),
        icon: Truck,
        roles: ['buyer', 'vendor_manager', 'finance_admin'],
    },
    {
        label: 'Bulk CSV imports',
        href: bulkImports.url(),
        icon: FileUp,
        roles: ['buyer'],
    },
    {
        label: 'Invoices',
        href: invoices.url(),
        icon: Receipt,
        roles: ['buyer', 'vendor_manager', 'finance_admin'],
    },
    {
        label: 'Products & stock',
        href: products.url(),
        icon: Package,
        roles: ['vendor_manager'],
    },
    {
        label: 'Price lists',
        href: priceLists.url(),
        icon: Tags,
        roles: ['vendor_manager'],
    },
    {
        label: 'Vendors',
        href: vendors.url(),
        icon: Store,
        roles: ['finance_admin'],
    },
    {
        label: 'Companies',
        href: companies.url(),
        icon: Building2,
        roles: ['finance_admin'],
    },
    {
        label: 'Users',
        href: users.url(),
        icon: Users,
        roles: ['finance_admin'],
    },
    {
        label: 'Audit log',
        href: auditLogs.url(),
        icon: ScrollText,
        roles: ['finance_admin'],
    },
    {
        label: 'Notifications',
        href: notifications.url(),
        icon: Bell,
        roles: ['buyer', 'vendor_manager', 'finance_admin'],
    },
    {
        label: 'Horizon',
        href: '/horizon',
        icon: Activity,
        roles: ['finance_admin'],
        external: true,
    },
];

const page = usePage();
const user = computed(() => page.props.auth.user);
const organisation = computed(
    () => user.value?.company?.name ?? user.value?.vendor?.name ?? 'Meridian',
);
const visibleItems = computed(() =>
    navigation.filter(
        (item) => user.value && item.roles.includes(user.value.role),
    ),
);

const linkClass =
    'flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium';

function isCurrent(item: NavigationItem): boolean {
    const path = page.url.split('?')[0] ?? '';

    return path === item.href || path.startsWith(`${item.href}/`);
}
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <DemoBanner />
        <div class="flex flex-1 flex-col lg:flex-row">
            <aside
                class="flex flex-col gap-4 bg-slate-900 p-4 text-slate-300 lg:w-60 lg:shrink-0 lg:gap-8 lg:py-6"
            >
                <div class="px-3">
                    <p class="font-semibold tracking-tight text-white">
                        Meridian B2B
                    </p>
                    <p class="text-sm">{{ organisation }}</p>
                </div>

                <nav aria-label="Main" class="flex flex-wrap gap-1 lg:flex-col">
                    <template v-for="item in visibleItems" :key="item.href">
                        <a
                            v-if="item.external"
                            :href="item.href"
                            target="_blank"
                            rel="noopener"
                            :class="linkClass"
                            class="hover:bg-slate-800 hover:text-white"
                        >
                            <component
                                :is="item.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                            {{ item.label }}
                            <span class="sr-only">(opens in a new tab)</span>
                        </a>
                        <Link
                            v-else
                            :href="item.href"
                            :aria-current="isCurrent(item) ? 'page' : undefined"
                            :class="[
                                linkClass,
                                isCurrent(item)
                                    ? 'bg-slate-800 text-white'
                                    : 'hover:bg-slate-800 hover:text-white',
                            ]"
                        >
                            <component
                                :is="item.icon"
                                class="size-4"
                                aria-hidden="true"
                            />
                            {{ item.label }}
                        </Link>
                    </template>
                </nav>

                <div
                    v-if="user"
                    class="flex items-center justify-between gap-3 px-3 lg:mt-auto"
                >
                    <div class="min-w-0 text-sm">
                        <p class="truncate font-medium text-white">
                            {{ user.name }}
                        </p>
                        <p>{{ roleLabels[user.role] }}</p>
                    </div>
                    <Link
                        :href="logout.url()"
                        method="post"
                        as="button"
                        aria-label="Log out"
                        class="cursor-pointer rounded-md p-2 hover:bg-slate-800 hover:text-white"
                    >
                        <LogOut class="size-4" aria-hidden="true" />
                    </Link>
                </div>
            </aside>

            <main class="min-w-0 flex-1 p-4 lg:px-8 lg:pt-4 lg:pb-8">
                <div v-if="user" class="mb-2 flex justify-end">
                    <NotificationBell />
                </div>
                <FlashMessages />
                <slot />
            </main>
        </div>
    </div>
</template>
