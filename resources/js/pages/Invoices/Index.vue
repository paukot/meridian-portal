<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import { inputClass, primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/composables/dates';
import { useMoney } from '@/composables/useMoney';
import { index, show } from '@/routes/invoices';
import { show as showOrder } from '@/routes/orders';
import type { InvoiceStatus, Option } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

const props = defineProps<{
    invoices: Paginated<{
        id: number;
        invoice_number: string;
        status: InvoiceStatus;
        currency: string;
        total_cents: number;
        company: Option;
        vendor: Option;
        order: { id: number; number: string };
        /** Null until the PDF is ready. */
        issued_at: string | null;
        due_at: string | null;
    }>;
    filters: {
        status: InvoiceStatus | null;
        search: string;
    };
}>();

const { formatMoney } = useMoney();
const page = usePage();
const role = computed(() => page.props.auth.user?.role);

const filters = reactive({ ...props.filters });

const tabs: { label: string; status: InvoiceStatus | null }[] = [
    { label: 'All', status: null },
    { label: 'Generating', status: 'generating' },
    { label: 'Issued', status: 'issued' },
    { label: 'Overdue', status: 'overdue' },
    { label: 'Paid', status: 'paid' },
    { label: 'Void', status: 'void' },
];

function urlFor(status: InvoiceStatus | null): string {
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
    <PageHeader title="Invoices" />

    <nav
        aria-label="Invoice status"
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
            aria-label="Search by invoice or order number"
            placeholder="Invoice or order number"
            maxlength="200"
            :class="inputClass"
            class="sm:max-w-72"
        />
        <button type="submit" :class="primaryButton">Search</button>
    </form>

    <DataTable
        caption="Invoices"
        :is-empty="invoices.data.length === 0"
        empty-text="No invoices match these filters."
    >
        <thead>
            <tr>
                <th scope="col">Invoice</th>
                <th scope="col">Order</th>
                <th v-if="role !== 'buyer'" scope="col">Company</th>
                <th v-if="role !== 'vendor_manager'" scope="col">Vendor</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Total</th>
                <th scope="col">Issued</th>
                <th scope="col">Due</th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="invoice in invoices.data"
                :key="invoice.id"
                :data-testid="`invoice-row-${invoice.invoice_number}`"
            >
                <td class="whitespace-nowrap">
                    <Link :href="show.url(invoice.id)" :class="textLink">{{
                        invoice.invoice_number
                    }}</Link>
                </td>
                <td class="whitespace-nowrap">
                    <Link
                        :href="showOrder.url(invoice.order.id)"
                        :class="textLink"
                        >{{ invoice.order.number }}</Link
                    >
                </td>
                <td v-if="role !== 'buyer'">{{ invoice.company.name }}</td>
                <td v-if="role !== 'vendor_manager'">
                    {{ invoice.vendor.name }}
                </td>
                <td><StatusBadge :status="invoice.status" /></td>
                <td class="text-right whitespace-nowrap tabular-nums">
                    {{ formatMoney(invoice.total_cents, invoice.currency) }}
                </td>
                <td class="whitespace-nowrap tabular-nums">
                    {{
                        invoice.issued_at ? formatDate(invoice.issued_at) : '–'
                    }}
                </td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ invoice.due_at ? formatDate(invoice.due_at) : '–' }}
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="invoices" />
</template>
