<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ActiveBadge from '@/components/ActiveBadge.vue';
import { primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { useMoney } from '@/composables/useMoney';
import { create, edit } from '@/routes/admin/companies';
import type { Paginated } from '@/types/pagination';

defineProps<{
    companies: Paginated<{
        id: number;
        name: string;
        tax_id: string;
        currency: string;
        credit_limit_cents: number;
        auto_approve_within_credit: boolean;
        users_count: number;
        is_active: boolean;
    }>;
}>();

const { formatMoney } = useMoney();
</script>

<template>
    <PageHeader title="Companies">
        <Link :href="create.url()" :class="primaryButton">New company</Link>
    </PageHeader>

    <DataTable
        caption="Companies"
        :is-empty="companies.data.length === 0"
        empty-text="No companies yet."
    >
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Tax ID</th>
                <th scope="col">Currency</th>
                <th scope="col" class="text-right">Credit limit</th>
                <th scope="col">Quote approval</th>
                <th scope="col" class="text-right">Users</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="row in companies.data" :key="row.id">
                <td>
                    <Link :href="edit.url(row.id)" :class="textLink">
                        {{ row.name }}
                    </Link>
                </td>
                <td class="whitespace-nowrap">{{ row.tax_id }}</td>
                <td>{{ row.currency }}</td>
                <td class="text-right tabular-nums">
                    {{
                        row.credit_limit_cents === 0
                            ? 'Unlimited'
                            : formatMoney(row.credit_limit_cents, row.currency)
                    }}
                </td>
                <td>
                    {{
                        row.auto_approve_within_credit
                            ? 'Automatic within limit'
                            : 'By vendor'
                    }}
                </td>
                <td class="text-right tabular-nums">{{ row.users_count }}</td>
                <td><ActiveBadge :is-active="row.is_active" /></td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="companies" />
</template>
