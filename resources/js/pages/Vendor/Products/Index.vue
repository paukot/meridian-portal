<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActiveBadge from '@/components/ActiveBadge.vue';
import {
    inputClass,
    primaryButton,
    secondaryButton,
    textLink,
} from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import StockDialog from '@/components/StockDialog.vue';
import { useMoney } from '@/composables/useMoney';
import { create, edit, index } from '@/routes/vendor/products';
import type { Paginated } from '@/types/pagination';

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    base_price_cents: number;
    currency: string;
    stock_on_hand: number;
    held_quantity: number;
    is_active: boolean;
}

const props = defineProps<{
    products: Paginated<ProductRow>;
    filters: { search: string };
}>();

const { formatMoney } = useMoney();

const search = ref(props.filters.search);
const adjusting = ref<ProductRow | null>(null);
const isStockDialogOpen = computed({
    get: () => adjusting.value !== null,
    set: (isOpen) => {
        if (!isOpen) {
            adjusting.value = null;
        }
    },
});

function applySearch(): void {
    router.get(
        index.url(),
        { search: search.value || undefined },
        { preserveState: true, replace: true },
    );
}
</script>

<template>
    <PageHeader title="Products & stock">
        <Link :href="create.url()" :class="primaryButton">New product</Link>
    </PageHeader>

    <form role="search" class="mb-4 flex gap-3" @submit.prevent="applySearch">
        <input
            v-model="search"
            type="search"
            aria-label="Search by SKU or name"
            placeholder="SKU or name"
            maxlength="200"
            :class="inputClass"
            class="sm:max-w-72"
        />
        <button type="submit" :class="secondaryButton">Search</button>
    </form>

    <DataTable
        caption="Products"
        :is-empty="products.data.length === 0"
        :empty-text="
            filters.search
                ? 'No products match this search.'
                : 'No products yet. Create the first one.'
        "
    >
        <thead>
            <tr>
                <th scope="col">SKU</th>
                <th scope="col">Name</th>
                <th scope="col" class="text-right">Base price</th>
                <th scope="col" class="text-right">On hand</th>
                <th scope="col" class="text-right">Held</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            <tr
                v-for="product in products.data"
                :key="product.id"
                :data-testid="`product-row-${product.sku}`"
            >
                <td class="font-mono whitespace-nowrap">
                    <Link :href="edit.url(product.id)" :class="textLink">
                        {{ product.sku }}
                    </Link>
                </td>
                <td class="min-w-40">{{ product.name }}</td>
                <td class="text-right tabular-nums">
                    {{
                        formatMoney(product.base_price_cents, product.currency)
                    }}
                </td>
                <td class="text-right tabular-nums">
                    {{ product.stock_on_hand }}
                </td>
                <td class="text-right tabular-nums">
                    {{ product.held_quantity }}
                </td>
                <td><ActiveBadge :is-active="product.is_active" /></td>
                <td class="text-right">
                    <button
                        type="button"
                        :class="secondaryButton"
                        :aria-label="`Adjust stock of ${product.sku}`"
                        @click="adjusting = product"
                    >
                        Adjust
                    </button>
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="products" />

    <StockDialog
        v-if="adjusting"
        :key="adjusting.id"
        v-model:open="isStockDialogOpen"
        :product="adjusting"
    />
</template>
