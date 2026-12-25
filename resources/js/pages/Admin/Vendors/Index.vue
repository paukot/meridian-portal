<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ActiveBadge from '@/components/ActiveBadge.vue';
import { primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { useMoney } from '@/composables/useMoney';
import { create, edit } from '@/routes/admin/vendors';
import type { Paginated } from '@/types/pagination';

defineProps<{
    vendors: Paginated<{
        id: number;
        name: string;
        slug: string;
        tax_id: string;
        currency: string;
        default_tax_rate_bps: number;
        default_payment_terms_days: number;
        users_count: number;
        is_active: boolean;
    }>;
}>();

const { formatBps } = useMoney();
</script>

<template>
    <PageHeader title="Vendors">
        <Link :href="create.url()" :class="primaryButton">New vendor</Link>
    </PageHeader>

    <DataTable
        caption="Vendors"
        :is-empty="vendors.data.length === 0"
        empty-text="No vendors yet."
    >
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Tax ID</th>
                <th scope="col">Currency</th>
                <th scope="col" class="text-right">VAT rate</th>
                <th scope="col" class="text-right">Payment terms</th>
                <th scope="col" class="text-right">Users</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="row in vendors.data" :key="row.id">
                <td>
                    <Link :href="edit.url(row.id)" :class="textLink">
                        {{ row.name }}
                    </Link>
                </td>
                <td class="whitespace-nowrap">{{ row.tax_id }}</td>
                <td>{{ row.currency }}</td>
                <td class="text-right tabular-nums">
                    {{ formatBps(row.default_tax_rate_bps) }}
                </td>
                <td class="text-right tabular-nums">
                    {{ row.default_payment_terms_days }} days
                </td>
                <td class="text-right tabular-nums">{{ row.users_count }}</td>
                <td><ActiveBadge :is-active="row.is_active" /></td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="vendors" />
</template>
