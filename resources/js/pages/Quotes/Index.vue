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
import { create, index, show } from '@/routes/quotes';
import type { Option, QuoteStatus } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

const props = defineProps<{
    quotes: Paginated<{
        id: number;
        number: string;
        status: QuoteStatus;
        currency: string;
        total_cents: number;
        notes: string | null;
        company: Option;
        vendor: Option;
        created_at: string;
    }>;
    vendors: Option[] | null;
    filters: {
        status: QuoteStatus | null;
        vendor_id: number | null;
        search: string;
    };
}>();

const { formatMoney } = useMoney();
const page = usePage();
const role = computed(() => page.props.auth.user?.role);

const filters = reactive({ ...props.filters });

const tabs = computed(() => {
    const all: { label: string; status: QuoteStatus | null }[] = [
        { label: 'All', status: null },
        { label: 'Draft', status: 'draft' },
        { label: 'Submitted', status: 'submitted' },
        { label: 'Approved', status: 'approved' },
        { label: 'Rejected', status: 'rejected' },
        { label: 'Converted', status: 'converted' },
        { label: 'Expired', status: 'expired' },
    ];

    // Vendors never see drafts.
    return role.value === 'vendor_manager'
        ? all.filter((tab) => tab.status !== 'draft')
        : all;
});

function urlFor(status: QuoteStatus | null): string {
    return index.url({
        query: {
            status: status ?? undefined,
            vendor_id: filters.vendor_id ?? undefined,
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
    <PageHeader title="Quotes">
        <Link
            v-if="role === 'buyer'"
            :href="create.url()"
            :class="primaryButton"
            >New quote</Link
        >
    </PageHeader>

    <nav
        aria-label="Quote status"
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
        <select
            v-if="vendors"
            v-model="filters.vendor_id"
            aria-label="Vendor"
            :class="inputClass"
            class="sm:max-w-56"
            @change="applyFilters"
        >
            <option :value="null">All vendors</option>
            <option
                v-for="vendor in vendors"
                :key="vendor.id"
                :value="vendor.id"
            >
                {{ vendor.name }}
            </option>
        </select>
        <input
            v-model="filters.search"
            type="search"
            aria-label="Search by quote number or notes"
            placeholder="Quote number or notes"
            maxlength="200"
            :class="inputClass"
            class="sm:max-w-72"
        />
        <button type="submit" :class="primaryButton">Search</button>
    </form>

    <DataTable
        caption="Quotes"
        :is-empty="quotes.data.length === 0"
        empty-text="No quotes match these filters."
    >
        <thead>
            <tr>
                <th scope="col">Quote</th>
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
                v-for="quote in quotes.data"
                :key="quote.id"
                :data-testid="`quote-row-${quote.number}`"
            >
                <td>
                    <Link
                        :href="show.url(quote.id)"
                        :class="textLink"
                        class="whitespace-nowrap"
                        >{{ quote.number }}</Link
                    >
                    <p
                        v-if="quote.notes"
                        class="line-clamp-1 max-w-64 text-slate-600"
                    >
                        {{ quote.notes }}
                    </p>
                </td>
                <td>
                    {{
                        role === 'buyer'
                            ? quote.vendor.name
                            : quote.company.name
                    }}
                </td>
                <td v-if="role === 'finance_admin'">
                    {{ quote.vendor.name }}
                </td>
                <td><StatusBadge :status="quote.status" /></td>
                <td class="text-right whitespace-nowrap tabular-nums">
                    {{ formatMoney(quote.total_cents, quote.currency) }}
                </td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ formatDate(quote.created_at) }}
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="quotes" />
</template>
