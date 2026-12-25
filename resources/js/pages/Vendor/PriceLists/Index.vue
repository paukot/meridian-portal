<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import type { Tone } from '@/components/ToneBadge.vue';
import ToneBadge from '@/components/ToneBadge.vue';
import { create, edit } from '@/routes/vendor/price-lists';
import type { Option } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

type State = 'active' | 'upcoming' | 'ended' | 'inactive';

defineProps<{
    priceLists: Paginated<{
        id: number;
        name: string;
        company: Option;
        valid_from: string;
        valid_until: string | null;
        items_count: number;
        state: State;
    }>;
}>();

const states: Record<State, { label: string; tone: Tone }> = {
    active: { label: 'Active', tone: 'emerald' },
    upcoming: { label: 'Upcoming', tone: 'blue' },
    ended: { label: 'Ended', tone: 'neutral' },
    inactive: { label: 'Inactive', tone: 'neutral' },
};
</script>

<template>
    <PageHeader
        title="Price lists"
        description="Contract prices replace the base price and volume discounts for one company."
    >
        <Link :href="create.url()" :class="primaryButton">New price list</Link>
    </PageHeader>

    <DataTable
        caption="Price lists"
        :is-empty="priceLists.data.length === 0"
        empty-text="No price lists yet. Create one to give a company its own prices."
    >
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Company</th>
                <th scope="col">Valid from</th>
                <th scope="col">Valid until</th>
                <th scope="col" class="text-right">Products</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="priceList in priceLists.data" :key="priceList.id">
                <td>
                    <Link :href="edit.url(priceList.id)" :class="textLink">
                        {{ priceList.name }}
                    </Link>
                </td>
                <td>{{ priceList.company.name }}</td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ priceList.valid_from }}
                </td>
                <td class="whitespace-nowrap tabular-nums">
                    {{ priceList.valid_until ?? 'No end date' }}
                </td>
                <td class="text-right tabular-nums">
                    {{ priceList.items_count }}
                </td>
                <td>
                    <ToneBadge :tone="states[priceList.state].tone">
                        {{ states[priceList.state].label }}
                    </ToneBadge>
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="priceLists" />
</template>
