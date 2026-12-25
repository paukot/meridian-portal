<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/components/PageHeader.vue';
import QuoteBuilder from '@/components/QuoteBuilder.vue';
import VendorPicker from '@/components/VendorPicker.vue';
import { orderableItems, useDraftCart } from '@/composables/draftCart';
import { create } from '@/routes/quotes';
import type { Option, OrderableProduct, VendorTerms } from '@/types/domain';

const props = defineProps<{
    vendors: Option[];
    vendor: VendorTerms | null;
    products: OrderableProduct[];
}>();

const cart = useDraftCart(usePage().props.auth.user?.id ?? 0);
const items = computed(() =>
    orderableItems(cart.value, props.vendor?.id, props.products),
);

function clearCart(): void {
    cart.value = null;
}
</script>

<template>
    <PageHeader
        title="New quote"
        description="Save a draft, then submit it to the vendor for approval."
    />

    <VendorPicker
        :vendors="vendors"
        :vendor-id="vendor?.id"
        document="quote"
        :url-for="(id) => create.url({ query: { vendor_id: id } })"
    />

    <QuoteBuilder
        v-if="vendor"
        :key="vendor.id"
        :quote-id="null"
        :vendor="vendor"
        :products="products"
        :items="items"
        notes=""
        :after-create="clearCart"
    />
</template>
