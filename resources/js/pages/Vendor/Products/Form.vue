<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { primaryButton, secondaryButton } from '@/components/controls';
import DecimalInput from '@/components/DecimalInput.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import VolumeTiersEditor from '@/components/VolumeTiersEditor.vue';
import { index, store, update } from '@/routes/vendor/products';
import type { VolumeTier } from '@/types/domain';

const props = defineProps<{
    product: {
        id: number;
        sku: string;
        name: string;
        description: string | null;
        base_price_cents: number;
        is_active: boolean;
    } | null;
    tiers: VolumeTier[];
    currency: string;
}>();

const form = useForm({
    sku: props.product?.sku ?? '',
    name: props.product?.name ?? '',
    description: props.product?.description ?? '',
    base_price_cents: props.product?.base_price_cents ?? null,
    is_active: props.product?.is_active ?? true,
    stock_on_hand: 0,
});

function submit(): void {
    if (props.product) {
        form.put(update.url(props.product.id), { preserveScroll: true });
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <PageHeader :title="product ? product.sku : 'New product'" />

    <form
        class="flex max-w-2xl flex-col gap-4 rounded-lg border border-slate-200 bg-white p-6"
        @submit.prevent="submit"
    >
        <FormField
            v-slot="{ field }"
            label="SKU"
            hint="Saved in capital letters."
            :error="form.errors.sku"
        >
            <input v-bind="field" v-model="form.sku" required maxlength="64" />
        </FormField>
        <FormField v-slot="{ field }" label="Name" :error="form.errors.name">
            <input
                v-bind="field"
                v-model="form.name"
                required
                maxlength="200"
            />
        </FormField>
        <FormField
            v-slot="{ field }"
            label="Description"
            :error="form.errors.description"
        >
            <textarea
                v-bind="field"
                v-model="form.description"
                rows="3"
                maxlength="5000"
            ></textarea>
        </FormField>
        <FormField
            v-slot="{ field }"
            :label="`Base price (${currency})`"
            :error="form.errors.base_price_cents"
        >
            <DecimalInput
                v-bind="field"
                v-model="form.base_price_cents"
                required
            />
        </FormField>
        <FormField
            v-if="!product"
            v-slot="{ field }"
            label="Opening stock"
            :error="form.errors.stock_on_hand"
        >
            <input
                v-bind="field"
                v-model.number="form.stock_on_hand"
                type="number"
                min="0"
                step="1"
                required
            />
        </FormField>
        <label class="flex items-center gap-2 text-sm">
            <input v-model="form.is_active" type="checkbox" class="size-4" />
            Buyers can see and order this product
        </label>
        <div class="flex justify-end gap-2">
            <Link :href="index.url()" :class="secondaryButton">
                Back to products
            </Link>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ product ? 'Save product' : 'Create product' }}
            </button>
        </div>
    </form>

    <VolumeTiersEditor v-if="product" :product-id="product.id" :tiers="tiers" />
</template>
