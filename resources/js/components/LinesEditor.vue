<script setup lang="ts">
import { Plus, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import { secondaryButton } from '@/components/controls';
import FormField from '@/components/FormField.vue';
import PricingSourceBadge from '@/components/PricingSourceBadge.vue';
import { documentTotals } from '@/composables/documentTotals';
import { useLineChoices } from '@/composables/lineChoices';
import type { LinesForm } from '@/composables/linesForm';
import { priceForQuantity } from '@/composables/priceBreaks';
import { useMoney } from '@/composables/useMoney';
import type { OrderableProduct, PriceBreak, VendorTerms } from '@/types/domain';

const props = defineProps<{
    form: LinesForm;
    vendor: VendorTerms;
    products: OrderableProduct[];
    /** Names of products on the form that may no longer be for sale. */
    labels?: Map<number, string>;
}>();

defineEmits<{ submit: [] }>();

const { formatMoney, formatBps } = useMoney();

const productsById = computed(
    () => new Map(props.products.map((product) => [product.id, product])),
);

const lines = computed(() =>
    props.form.items.map((item) => {
        const product = productsById.value.get(item.product_id ?? 0);
        const quantity = Number(item.quantity);
        const price: PriceBreak | undefined =
            product && Number.isInteger(quantity) && quantity > 0
                ? priceForQuantity(product.prices, quantity)
                : undefined;

        return {
            product,
            price,
            totalCents: price ? price.unit_price_cents * quantity : null,
            isUnavailable: item.product_id !== null && !product,
            isShort: product !== undefined && quantity > product.available,
        };
    }),
);

const { activeLine, choicesFor } = useLineChoices(
    () => props.form.items,
    () => props.products,
);

const totals = computed(() =>
    documentTotals(
        lines.value.map((line) => line.totalCents ?? 0),
        props.vendor.default_tax_rate_bps,
    ),
);

function errorFor(name: string): string | undefined {
    return (props.form.errors as Partial<Record<string, string>>)[name];
}

function productError(line: number): string | undefined {
    return lines.value[line]?.isUnavailable
        ? 'No longer available. Remove this line to continue.'
        : errorFor(`items.${line}.product_id`);
}

function stockHint(line: number): string | undefined {
    const { product, isShort } = lines.value[line] ?? {};

    if (!product) {
        return undefined;
    }

    return isShort
        ? `Only ${product.available} available now.`
        : `${product.available} available`;
}

function remove(line: number): void {
    props.form.items.splice(line, 1);
    props.form.clearErrors();
}
</script>

<template>
    <form
        class="@container flex max-w-4xl flex-col gap-6 rounded-lg border border-slate-200 bg-white p-4 sm:p-6"
        @submit.prevent="$emit('submit')"
    >
        <fieldset class="flex flex-col gap-4">
            <legend class="sr-only">Products</legend>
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
                class="grid grid-cols-[1fr_1fr_auto] items-start gap-3 border-b border-slate-200 pb-4 @3xl:grid-cols-[minmax(0,2fr)_8rem_8rem_8rem_auto]"
                data-testid="quote-line"
            >
                <FormField
                    v-slot="{ field }"
                    label="Product"
                    :error="productError(line)"
                    class="col-span-3 @3xl:col-span-1"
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
                            v-if="lines[line]?.isUnavailable"
                            :value="item.product_id"
                        >
                            {{ labels?.get(item.product_id ?? 0) }}
                        </option>
                        <option
                            v-for="product in choicesFor(item, line)"
                            :key="product.id"
                            :value="product.id"
                        >
                            {{ product.sku }} · {{ product.name }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ field }"
                    label="Quantity"
                    :hint="stockHint(line)"
                    :error="errorFor(`items.${line}.quantity`)"
                    class="col-span-2 @3xl:col-span-1"
                >
                    <input
                        v-bind="field"
                        v-model.number="item.quantity"
                        type="number"
                        min="1"
                        max="1000000"
                        step="1"
                        required
                    />
                </FormField>
                <button
                    type="button"
                    :class="secondaryButton"
                    class="mt-6.5 @3xl:order-last"
                    :aria-label="`Remove line ${line + 1}`"
                    @click="remove(line)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
                <dl
                    class="contents text-sm tabular-nums @3xl:[&>div]:text-right"
                >
                    <div>
                        <dt class="font-medium">Unit price</dt>
                        <dd class="mt-3.5">
                            <template v-if="lines[line]?.price">
                                {{
                                    formatMoney(
                                        lines[line].price.unit_price_cents,
                                        vendor.currency,
                                    )
                                }}
                                <PricingSourceBadge
                                    class="mt-1 block! w-fit @3xl:ml-auto"
                                    :source="lines[line].price.source"
                                />
                            </template>
                            <template v-else>—</template>
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium">Line total</dt>
                        <dd class="mt-3.5 font-semibold">
                            {{
                                lines[line]?.totalCents == null
                                    ? '—'
                                    : formatMoney(
                                          lines[line].totalCents,
                                          vendor.currency,
                                      )
                            }}
                        </dd>
                    </div>
                </dl>
            </div>
            <div>
                <button
                    type="button"
                    :class="secondaryButton"
                    :disabled="form.items.length >= products.length"
                    @click="form.items.push({ product_id: null, quantity: 1 })"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Add product
                </button>
            </div>
        </fieldset>

        <div class="grid items-start gap-6 sm:grid-cols-2">
            <FormField
                v-slot="{ field }"
                label="Notes"
                hint="For example your PO number. The vendor sees this."
                :error="form.errors.notes"
            >
                <textarea
                    v-bind="field"
                    v-model="form.notes"
                    rows="3"
                    maxlength="2000"
                />
            </FormField>
            <dl
                class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-sm tabular-nums [&_dd]:text-right"
            >
                <dt class="text-slate-600">Subtotal</dt>
                <dd>
                    {{ formatMoney(totals.subtotalCents, vendor.currency) }}
                </dd>
                <dt class="text-slate-600">
                    VAT ({{ formatBps(vendor.default_tax_rate_bps) }})
                </dt>
                <dd>{{ formatMoney(totals.taxCents, vendor.currency) }}</dd>
                <dt class="text-base font-semibold">Total</dt>
                <dd
                    class="text-base font-semibold"
                    data-testid="quote-builder-total"
                >
                    {{ formatMoney(totals.totalCents, vendor.currency) }}
                </dd>
            </dl>
        </div>

        <slot :total-cents="totals.totalCents" />
    </form>
</template>
