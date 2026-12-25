<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, LayoutDashboard, LogOut } from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import DemoBanner from '@/components/DemoBanner.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import { dashboard, logout } from '@/routes';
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
        label: 'Horizon',
        href: '/horizon',
        icon: Activity,
        roles: ['finance_admin'],
        external: true,
    },
];

const roleLabels: Record<UserRole, string> = {
    buyer: 'Buyer',
    vendor_manager: 'Vendor Manager',
    finance_admin: 'Finance Admin',
};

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
    return page.url.split('?')[0] === item.href;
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

                <nav aria-label="Main" class="flex gap-1 lg:flex-col">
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

            <main class="min-w-0 flex-1 p-4 lg:p-8">
                <FlashMessages />
                <slot />
            </main>
        </div>
    </div>
</template>
