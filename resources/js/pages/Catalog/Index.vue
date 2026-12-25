<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ActiveBadge from '@/components/ActiveBadge.vue';
import {
    inputClass,
    primaryButton,
    secondaryButton,
} from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import PricingSourceBadge from '@/components/PricingSourceBadge.vue';
import { addToCart, useDraftCart } from '@/composables/draftCart';
import { priceForQuantity } from '@/composables/priceBreaks';
import { useMoney } from '@/composables/useMoney';
import { catalog, checkout } from '@/routes';
import { create as createQuote } from '@/routes/quotes';
import type { Option, PriceBreak, VolumeTier } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

interface CatalogProduct {
    id: number;
    sku: string;
    name: string;
    description: string | null;
    base_price_cents: number;
    currency: string;
    is_active: boolean;
    vendor: Option;
    available: number;
    /** Null for buyers. */
    stock: { on_hand: number; held: number } | null;
    tiers: VolumeTier[];
    /** The buyer's own prices; null for other roles. */
    prices: PriceBreak[] | null;
}

const props = defineProps<{
    products: Paginated<CatalogProduct>;
    vendors: Option[] | null;
    filters: { vendor_id: number | null; search: string; in_stock: boolean };
}>();

const { formatMoney, formatBps } = useMoney();

const page = usePage();
const isBuyer = computed(() => page.props.auth.user?.role === 'buyer');

const cart = useDraftCart(page.props.auth.user?.id ?? 0);
/** Waiting for the buyer to confirm that the cart of another vendor is dropped. */
const pendingProduct = ref<CatalogProduct | null>(null);
const isSwitchOpen = computed({
    get: () => pendingProduct.value !== null,
    set: (isOpen) => {
        if (!isOpen) {
            pendingProduct.value = null;
        }
    },
});

const filters = reactive({ ...props.filters });
const quantities = reactive<Record<number, number>>({});

function applyFilters(): void {
    router.get(
        catalog.url(),
        {
            vendor_id: filters.vendor_id ?? undefined,
            search: filters.search || undefined,
            in_stock: filters.in_stock ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function currentPrice(product: CatalogProduct): PriceBreak | undefined {
    return priceForQuantity(product.prices ?? [], quantities[product.id] ?? 1);
}

function hasValidQuantity(product: CatalogProduct): boolean {
    const quantity = quantities[product.id] ?? 1;

    return Number.isInteger(quantity) && quantity > 0;
}

function add(product: CatalogProduct): void {
    cart.value = addToCart(cart.value, product.vendor, {
        product_id: product.id,
        quantity: quantities[product.id] ?? 1,
    });
    pendingProduct.value = null;
}

function requestAdd(product: CatalogProduct): void {
    if (cart.value && cart.value.vendor.id !== product.vendor.id) {
        pendingProduct.value = product;
    } else {
        add(product);
    }
}
</script>

<template>
    <PageHeader title="Catalog" />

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
            aria-label="Search by SKU or name"
            placeholder="SKU or name"
            maxlength="200"
            :class="inputClass"
            class="sm:max-w-72"
        />
        <label class="flex items-center gap-2 text-sm">
            <input
                v-model="filters.in_stock"
                type="checkbox"
                class="size-4"
                @change="applyFilters"
            />
            In stock only
        </label>
        <button type="submit" :class="primaryButton">Search</button>
    </form>

    <div
        v-if="isBuyer"
        aria-live="polite"
        class="sticky top-2 z-10 mb-4 empty:hidden"
    >
        <div
            v-if="cart"
            class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm"
            data-testid="draft-cart"
        >
            <p>
                Cart for {{ cart.vendor.name }}:
                <strong>
                    {{ cart.items.length }}
                    {{ cart.items.length === 1 ? 'product' : 'products' }}
                </strong>
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="cart = null"
                >
                    Clear
                </button>
                <Link
                    :href="
                        createQuote.url({
                            query: { vendor_id: cart.vendor.id },
                        })
                    "
                    :class="secondaryButton"
                    >Request quote</Link
                >
                <Link
                    :href="
                        checkout.url({ query: { vendor_id: cart.vendor.id } })
                    "
                    :class="primaryButton"
                    >Check out</Link
                >
            </div>
        </div>
    </div>

    <DataTable
        caption="Products"
        :is-empty="products.data.length === 0"
        empty-text="No products match these filters."
    >
        <thead>
            <tr>
                <th scope="col">Product</th>
                <template v-if="isBuyer">
                    <th scope="col">Quantity</th>
                    <th scope="col" class="text-right">Your unit price</th>
                </template>
                <th scope="col" class="text-right">Available</th>
                <th scope="col" class="text-right">Base price</th>
                <th v-if="!isBuyer" scope="col">Status</th>
            </tr>
        </thead>
        <tbody class="align-top">
            <tr
                v-for="product in products.data"
                :key="product.id"
                :data-testid="`catalog-row-${product.sku}`"
            >
                <td class="min-w-32 sm:min-w-44">
                    <p class="font-medium">{{ product.name }}</p>
                    <p class="font-mono text-xs">{{ product.sku }}</p>
                    <p class="mt-1 text-slate-600">{{ product.description }}</p>
                    <p v-if="vendors" class="text-slate-600">
                        {{ product.vendor.name }}
                    </p>
                </td>
                <template v-if="isBuyer">
                    <td>
                        <input
                            type="number"
                            min="1"
                            step="1"
                            :value="quantities[product.id] ?? 1"
                            :aria-label="`Quantity of ${product.sku}`"
                            :class="inputClass"
                            class="max-w-24 min-w-16 tabular-nums"
                            @input="
                                quantities[product.id] = (
                                    $event.target as HTMLInputElement
                                ).valueAsNumber
                            "
                        />
                        <button
                            type="button"
                            :class="secondaryButton"
                            class="mt-2 gap-1! px-2! py-1!"
                            :disabled="!hasValidQuantity(product)"
                            :aria-label="`Add ${product.sku} to cart`"
                            :data-testid="`catalog-add-quote-${product.sku}`"
                            @click="requestAdd(product)"
                        >
                            Add
                            <span class="hidden sm:inline">to cart</span>
                        </button>
                    </td>
                    <td class="text-right">
                        <p
                            class="font-semibold tabular-nums"
                            :data-testid="`catalog-price-${product.sku}`"
                        >
                            {{
                                formatMoney(
                                    currentPrice(product)?.unit_price_cents ??
                                        product.base_price_cents,
                                    product.currency,
                                )
                            }}
                        </p>
                        <PricingSourceBadge
                            :source="currentPrice(product)?.source ?? 'base'"
                            :data-testid="`catalog-pricing-badge-${product.sku}`"
                        />
                    </td>
                </template>
                <td class="text-right tabular-nums">
                    <span
                        :data-testid="`catalog-available-${product.sku}`"
                        :class="{
                            'font-medium text-rose-700':
                                product.available === 0,
                        }"
                        >{{ product.available }}</span
                    >
                    <p
                        v-if="product.stock"
                        class="text-xs whitespace-nowrap text-slate-600"
                    >
                        {{ product.stock.on_hand }} on hand,
                        {{ product.stock.held }} held
                    </p>
                </td>
                <td class="text-right whitespace-nowrap tabular-nums">
                    {{
                        formatMoney(product.base_price_cents, product.currency)
                    }}
                    <p
                        v-for="tier in product.tiers"
                        :key="tier.min_quantity"
                        class="text-xs text-slate-600"
                    >
                        {{ tier.min_quantity }}+ units: -{{
                            formatBps(tier.discount_bps)
                        }}
                    </p>
                </td>
                <td v-if="!isBuyer">
                    <ActiveBadge :is-active="product.is_active" />
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="products" />

    <ModalDialog
        v-model:open="isSwitchOpen"
        :title="`Start a cart for ${pendingProduct?.vendor.name}?`"
    >
        <p class="mt-2 text-sm text-slate-600">
            A quote or order has products of one vendor. This drops the products
            you picked from {{ cart?.vendor.name }}.
        </p>
        <div class="mt-6 flex justify-end gap-2">
            <button
                type="button"
                :class="secondaryButton"
                @click="isSwitchOpen = false"
            >
                Cancel
            </button>
            <button
                type="button"
                :class="primaryButton"
                @click="pendingProduct && add(pendingProduct)"
            >
                Start new cart
            </button>
        </div>
    </ModalDialog>
</template>
