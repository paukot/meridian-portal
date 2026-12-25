<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import QuoteBuilder from '@/components/QuoteBuilder.vue';
import { useDraftCart } from '@/composables/draftCart';
import { create } from '@/routes/quotes';
import type { Option, OrderableProduct, VendorTerms } from '@/types/domain';

const props = defineProps<{
    vendors: Option[];
    vendor: VendorTerms | null;
    products: OrderableProduct[];
}>();

const cart = useDraftCart(usePage().props.auth.user?.id ?? 0);

/** Products picked in the catalog, without any that left it since. */
const items = computed(() => {
    const orderable = new Set(props.products.map((product) => product.id));

    return cart.value && cart.value.vendor.id === props.vendor?.id
        ? cart.value.items.filter((item) => orderable.has(item.product_id))
        : [];
});

function clearCart(): void {
    cart.value = null;
}

function chooseVendor(event: Event): void {
    const vendorId = (event.target as HTMLSelectElement).value;

    router.get(
        create.url({ query: { vendor_id: vendorId } }),
        {},
        { replace: true },
    );
}
</script>

<template>
    <PageHeader
        title="New quote"
        description="Save a draft, then submit it to the vendor for approval."
    />

    <FormField
        v-slot="{ field }"
        label="Vendor"
        :hint="
            vendor
                ? 'Choosing another vendor clears the products below.'
                : 'A quote has products of one vendor.'
        "
        class="mb-6 max-w-sm"
    >
        <select v-bind="field" :value="vendor?.id ?? ''" @change="chooseVendor">
            <option value="" disabled>Choose a vendor</option>
            <option
                v-for="option in vendors"
                :key="option.id"
                :value="option.id"
            >
                {{ option.name }}
            </option>
        </select>
    </FormField>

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
