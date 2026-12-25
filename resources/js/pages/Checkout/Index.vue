<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CheckoutForm from '@/components/CheckoutForm.vue';
import PageHeader from '@/components/PageHeader.vue';
import VendorPicker from '@/components/VendorPicker.vue';
import { orderableItems, useDraftCart } from '@/composables/draftCart';
import { checkout } from '@/routes';
import type {
    CreditExposure,
    Option,
    OrderableProduct,
    VendorTerms,
} from '@/types/domain';

const props = defineProps<{
    vendors: Option[];
    vendor: VendorTerms | null;
    products: OrderableProduct[];
    credit: CreditExposure;
    holdMinutes: number;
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
        title="Checkout"
        description="Order directly at your current prices, without a quote."
    />

    <VendorPicker
        :vendors="vendors"
        :vendor-id="vendor?.id"
        document="order"
        :url-for="(id) => checkout.url({ query: { vendor_id: id } })"
    />

    <CheckoutForm
        v-if="vendor"
        :key="vendor.id"
        :vendor="vendor"
        :products="products"
        :items="items"
        :credit="credit"
        :hold-minutes="holdMinutes"
        :after-save="clearCart"
    />
</template>
