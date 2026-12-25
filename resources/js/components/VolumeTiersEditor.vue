<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import DecimalInput from '@/components/DecimalInput.vue';
import FormField from '@/components/FormField.vue';
import { tiers as syncTiers } from '@/routes/vendor/products';
import type { VolumeTier } from '@/types/domain';

const props = defineProps<{ productId: number; tiers: VolumeTier[] }>();

const form = useForm<{
    tiers: { min_quantity: number | null; discount_bps: number | null }[];
}>({ tiers: props.tiers.map((tier) => ({ ...tier })) });

function errorFor(
    index: number,
    name: 'min_quantity' | 'discount_bps',
): string | undefined {
    return (form.errors as Partial<Record<string, string>>)[
        `tiers.${index}.${name}`
    ];
}

function remove(index: number): void {
    form.tiers.splice(index, 1);
    form.clearErrors();
}

function submit(): void {
    form.put(syncTiers.url(props.productId), { preserveScroll: true });
}
</script>

<template>
    <section
        aria-labelledby="tiers-heading"
        class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6"
    >
        <h2 id="tiers-heading" class="font-semibold">Volume discounts</h2>
        <p class="mt-1 text-sm text-slate-600">
            Buyers without a contract price get the discount of the highest
            quantity they reach.
        </p>
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="submit">
            <div
                v-for="(tier, index) in form.tiers"
                :key="index"
                class="grid grid-cols-[1fr_1fr_auto] items-start gap-3"
            >
                <FormField
                    v-slot="{ field }"
                    label="From quantity"
                    :error="errorFor(index, 'min_quantity')"
                >
                    <input
                        v-bind="field"
                        v-model.number="tier.min_quantity"
                        type="number"
                        min="2"
                        step="1"
                        required
                    />
                </FormField>
                <FormField
                    v-slot="{ field }"
                    label="Discount (%)"
                    :error="errorFor(index, 'discount_bps')"
                >
                    <DecimalInput
                        v-bind="field"
                        v-model="tier.discount_bps"
                        required
                    />
                </FormField>
                <button
                    type="button"
                    :class="secondaryButton"
                    class="mt-6.5"
                    :aria-label="`Remove discount ${index + 1}`"
                    @click="remove(index)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
            </div>
            <p v-if="form.tiers.length === 0" class="text-sm text-slate-600">
                No volume discounts yet.
            </p>
            <div class="flex justify-between gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="
                        form.tiers.push({
                            min_quantity: null,
                            discount_bps: null,
                        })
                    "
                >
                    <Plus class="size-4" aria-hidden="true" />
                    Add discount
                </button>
                <button
                    type="submit"
                    :class="primaryButton"
                    :disabled="form.processing"
                >
                    Save discounts
                </button>
            </div>
        </form>
    </section>
</template>
