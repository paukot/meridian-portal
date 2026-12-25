<script setup lang="ts">
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import QuoteBuilder from '@/components/QuoteBuilder.vue';
import type { OrderableProduct, VendorTerms } from '@/types/domain';

const props = defineProps<{
    quote: {
        id: number;
        number: string;
        notes: string | null;
        items: {
            product_id: number;
            sku_snapshot: string;
            name_snapshot: string;
            quantity: number;
        }[];
    };
    vendor: VendorTerms;
    products: OrderableProduct[];
}>();

const items = computed(() =>
    props.quote.items.map((item) => ({
        product_id: item.product_id,
        quantity: item.quantity,
        label: `${item.sku_snapshot} · ${item.name_snapshot}`,
    })),
);
</script>

<template>
    <PageHeader
        :title="`Edit ${quote.number}`"
        :description="`Vendor: ${vendor.name}. Saving updates every line to today's price.`"
    />
    <QuoteBuilder
        :quote-id="quote.id"
        :vendor="vendor"
        :products="products"
        :items="items"
        :notes="quote.notes ?? ''"
    />
</template>
