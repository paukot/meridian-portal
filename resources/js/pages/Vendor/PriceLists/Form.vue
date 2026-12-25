<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    dangerButton,
    primaryButton,
    secondaryButton,
} from '@/components/controls';
import DecimalInput from '@/components/DecimalInput.vue';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useLineChoices } from '@/composables/lineChoices';
import { useMoney } from '@/composables/useMoney';
import { destroy, index, store, update } from '@/routes/vendor/price-lists';
import type { Option } from '@/types/domain';

interface ProductOption {
    id: number;
    sku: string;
    name: string;
    base_price_cents: number;
    is_active: boolean;
}

const props = defineProps<{
    priceList: {
        id: number;
        name: string;
        company_id: number;
        valid_from: string;
        valid_until: string | null;
        is_active: boolean;
        items: { product_id: number; unit_price_cents: number }[];
    } | null;
    companies: Option[];
    products: ProductOption[];
    currency: string;
}>();

const { formatMoney } = useMoney();
const isDeleteOpen = ref(false);

const form = useForm<{
    company_id: number | null;
    name: string;
    valid_from: string;
    valid_until: string;
    is_active: boolean;
    items: { product_id: number | null; unit_price_cents: number | null }[];
}>({
    company_id: props.priceList?.company_id ?? null,
    name: props.priceList?.name ?? '',
    valid_from: props.priceList?.valid_from ?? '',
    valid_until: props.priceList?.valid_until ?? '',
    is_active: props.priceList?.is_active ?? true,
    items: props.priceList?.items.map((item) => ({ ...item })) ?? [],
});

const productsById = computed(
    () => new Map(props.products.map((product) => [product.id, product])),
);

const { activeLine, choicesFor } = useLineChoices(
    () => form.items,
    () => props.products,
);

function errorFor(name: string): string | undefined {
    return (form.errors as Partial<Record<string, string>>)[name];
}

function basePriceHint(productId: number | null): string | undefined {
    const product = productsById.value.get(productId ?? 0);

    return product
        ? `Base ${formatMoney(product.base_price_cents, props.currency)}`
        : undefined;
}

function remove(line: number): void {
    form.items.splice(line, 1);
    form.clearErrors();
}

function submit(): void {
    if (props.priceList) {
        form.put(update.url(props.priceList.id));
    } else {
        form.post(store.url());
    }
}

function deleteList(): void {
    if (props.priceList) {
        router.delete(destroy.url(props.priceList.id));
    }
}
</script>

<template>
    <PageHeader :title="priceList ? priceList.name : 'New price list'">
        <button
            v-if="priceList"
            type="button"
            :class="dangerButton"
            @click="isDeleteOpen = true"
        >
            Delete
        </button>
    </PageHeader>

    <form
        class="flex max-w-3xl flex-col gap-4 rounded-lg border border-slate-200 bg-white p-6"
        @submit.prevent="submit"
    >
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <FormField
                v-slot="{ field }"
                label="Company"
                :hint="
                    priceList
                        ? undefined
                        : `Active companies that trade in ${currency}. Cannot be changed later.`
                "
                :error="form.errors.company_id"
            >
                <select
                    v-bind="field"
                    v-model="form.company_id"
                    required
                    :disabled="priceList !== null"
                >
                    <option :value="null" disabled>Choose a company</option>
                    <option
                        v-for="company in companies"
                        :key="company.id"
                        :value="company.id"
                    >
                        {{ company.name }}
                    </option>
                </select>
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Name"
                :error="form.errors.name"
            >
                <input
                    v-bind="field"
                    v-model="form.name"
                    required
                    maxlength="160"
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Valid from"
                hint="From the start of this day, UTC."
                :error="form.errors.valid_from"
            >
                <input
                    v-bind="field"
                    v-model="form.valid_from"
                    type="date"
                    required
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Valid until"
                hint="Through the end of this day, UTC. Leave empty for no end."
                :error="form.errors.valid_until"
            >
                <input
                    v-bind="field"
                    v-model="form.valid_until"
                    type="date"
                    :min="form.valid_from"
                />
            </FormField>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input v-model="form.is_active" type="checkbox" class="size-4" />
            Active
        </label>

        <fieldset class="flex flex-col gap-4 border-t border-slate-200 pt-4">
            <legend class="sr-only">Contract prices</legend>
            <h2 class="font-semibold">Contract prices</h2>
            <p
                v-if="errorFor('items')"
                role="alert"
                class="text-sm text-rose-700"
            >
                {{ errorFor('items') }}
            </p>
            <div
                v-for="(item, line) in form.items"
                :key="line"
                class="grid grid-cols-[1fr_auto] items-start gap-3 sm:grid-cols-[2fr_1fr_auto]"
            >
                <FormField
                    v-slot="{ field }"
                    label="Product"
                    :error="errorFor(`items.${line}.product_id`)"
                    class="col-span-2 sm:col-span-1"
                >
                    <select
                        v-bind="field"
                        v-model="item.product_id"
                        required
                        @focus="activeLine = line"
                        @pointerdown="activeLine = line"
                    >
                        <option :value="null" disabled>Choose a product</option>
                        <option
                            v-for="product in choicesFor(item, line)"
                            :key="product.id"
                            :value="product.id"
                        >
                            {{ product.sku }} · {{ product.name
                            }}{{ product.is_active ? '' : ' (inactive)' }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ field }"
                    :label="`Unit price (${currency})`"
                    :hint="basePriceHint(item.product_id)"
                    :error="errorFor(`items.${line}.unit_price_cents`)"
                >
                    <DecimalInput
                        v-bind="field"
                        v-model="item.unit_price_cents"
                        required
                    />
                </FormField>
                <button
                    type="button"
                    :class="secondaryButton"
                    class="mt-6.5"
                    :aria-label="`Remove price ${line + 1}`"
                    @click="remove(line)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
            </div>
            <div>
                <button
                    type="button"
                    :class="secondaryButton"
                    :disabled="form.items.length >= products.length"
                    @click="
                        form.items.push({
                            product_id: null,
                            unit_price_cents: null,
                        })
                    "
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Add product
                </button>
            </div>
        </fieldset>

        <div class="flex justify-end gap-2">
            <Link :href="index.url()" :class="secondaryButton">Cancel</Link>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ priceList ? 'Save price list' : 'Create price list' }}
            </button>
        </div>
    </form>

    <ModalDialog
        v-model:open="isDeleteOpen"
        :title="`Delete ${priceList?.name}?`"
    >
        <p class="mt-2 text-sm text-slate-600">
            The company goes back to base prices and volume discounts. Existing
            quotes and orders keep their prices.
        </p>
        <div class="mt-6 flex justify-end gap-2">
            <button
                type="button"
                :class="secondaryButton"
                @click="isDeleteOpen = false"
            >
                Cancel
            </button>
            <button type="button" :class="dangerButton" @click="deleteList">
                Delete price list
            </button>
        </div>
    </ModalDialog>
</template>
