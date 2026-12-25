<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { inputClass, primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import ExpiryCountdown from '@/components/ExpiryCountdown.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/composables/dates';
import { useMoney } from '@/composables/useMoney';
import { checkout } from '@/routes';
import { index, show } from '@/routes/orders';
import type { Option, OrderStatus } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

const props = defineProps<{
    orders: Paginated<{
        id: number;
        number: string;
        status: OrderStatus;
        currency: string;
        total_cents: number;
        notes: string | null;
        company: Option;
        vendor: Option;
        /** Null once the order no longer waits for the vendor. */
        hold_expires_at: string | null;
        created_at: string;
    }>;
    filters: {
        status: OrderStatus | null;
        search: string;
    };
}>();

const { formatMoney } = useMoney();
const page = usePage();
const role = computed(() => page.props.auth.user?.role);

const filters = reactive({ ...props.filters });

const tabs: { label: string; status: OrderStatus | null }[] = [
    { label: 'All', status: null },
    { label: 'Pending Confirmation', status: 'pending_confirmation' },
    { label: 'Confirmed', status: 'confirmed' },
    { label: 'Partially Fulfilled', status: 'partially_fulfilled' },
    { label: 'Fulfilled', status: 'fulfilled' },
    { label: 'Cancelled', status: 'cancelled' },
    { label: 'Expired', status: 'expired' },
];

function urlFor(status: OrderStatus | null): string {
    return index.url({
        query: {
            status: status ?? undefined,
            search: filters.search || undefined,
        },
    });
}

function applyFilters(): void {
    router.get(
        urlFor(props.filters.status),
        {},
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <PageHeader title="Orders">
        <Link
            v-if="role === 'buyer'"
            :href="checkout.url()"
            :class="primaryButton"
            >New order</Link
        >
    </PageHeader>

    <nav
        aria-label="Order status"
        class="mb-4 flex flex-wrap gap-1 border-b border-slate-200"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="urlFor(tab.status)"
            :aria-current="filters.status === tab.status ? 'page' : undefined"
            class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
            :class="
                filters.status === tab.status
                    ? 'border-blue-600 text-blue-700'
                    : 'border-transparent text-slate-600 hover:border-slate-400'
            "
            >{{ tab.label }}</Link
        >
    </nav>

    <form
        role="search"
        class="mb-4 flex flex-wrap items-center gap-3"
        @submit.prevent="applyFilters"
    >
        <input
            v-model="filters.search"
            type="search"
            aria-label="Search by order number or notes"
            placeholder="Order number or notes"
            maxlength="200"
            :class="inputClass"
            class="sm:max-w-72"
        />
        <button type="submit" :class="primaryButton">Search</button>
    </form>

    <DataTable
        caption="Orders"
        :is-empty="orders.data.length === 0"
        empty-text="No orders match these filters."
    >
        <thead>
            <tr>
                <th scope="col">Order</th>
                <th scope="col">
                    {{ role === 'buyer' ? 'Vendor' : 'Company' }}
                </th>
                <th v-if="role === 'finance_admin'" scope="col">Vendor</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Total</th>
                <th scope="col">Created</th>
            </tr>
        </thead>
        <tbody class="align-top">
            <tr
                v-for="order in orders.data"
                :key="order.id"
                :data-testid="`order-row-${order.number}`"
            >
                <td>
                    <Link
                        :href="show.url(order.id)"
                        :class="textLink"
                        class="whitespace-nowrap"
                        >{{ order.number }}</Link
                    >
                    <p
                        v-if="order.notes"
                        class="line-clamp-1 max-w-64 text-slate-600"
                    >
                        {{ order.notes }}
                    </p>
                </td>
                <td>
                    {{
                        role === 'buyer'
                            ? order.vendor.name
                            : order.company.name
                    }}
                </td>
                <td v-if="role === 'finance_admin'">
                    {{ order.vendor.name }}
                </td>
                <td>
                    <StatusBadge :status="order.status" />
                    <p
                        v-if="order.hold_expires_at"
                        class="mt-1 text-xs whitespace-nowrap text-slate-600"
                    >
                        Hold ends
                        <ExpiryCountdown :expires-at="order.hold_expires_at" />
                    </p>
                </td>
                <td class="text-right whitespace-nowrap tabular-nums">
                    {{ formatMoney(order.total_cents, order.currency) }}
                </td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ formatDate(order.created_at) }}
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="orders" />
</template>
