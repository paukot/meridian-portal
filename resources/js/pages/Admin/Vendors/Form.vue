<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AddressFields from '@/components/AddressFields.vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import DecimalInput from '@/components/DecimalInput.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { index, store, update } from '@/routes/admin/vendors';
import type { BillingAddress } from '@/types/domain';

const props = defineProps<{
    vendor: {
        id: number;
        name: string;
        tax_id: string;
        currency: string;
        slug: string;
        default_tax_rate_bps: number;
        default_payment_terms_days: number;
        billing_address: BillingAddress;
        is_active: boolean;
        is_currency_locked: boolean;
    } | null;
    currencies: string[];
}>();

const form = useForm({
    name: props.vendor?.name ?? '',
    tax_id: props.vendor?.tax_id ?? '',
    currency: props.vendor?.currency ?? props.currencies[0] ?? '',
    slug: props.vendor?.slug ?? '',
    default_tax_rate_bps: (props.vendor?.default_tax_rate_bps ?? 2300) as
        | number
        | null,
    default_payment_terms_days: props.vendor?.default_payment_terms_days ?? 30,
    billing_address: {
        street: props.vendor?.billing_address.street ?? '',
        city: props.vendor?.billing_address.city ?? '',
        postal_code: props.vendor?.billing_address.postal_code ?? '',
        country: props.vendor?.billing_address.country ?? '',
    },
    is_active: props.vendor?.is_active ?? true,
});

function submit(): void {
    if (props.vendor) {
        form.put(update.url(props.vendor.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <PageHeader :title="vendor ? vendor.name : 'New vendor'" />

    <form
        class="flex max-w-2xl flex-col gap-6 rounded-lg border border-slate-200 bg-white p-6"
        @submit.prevent="submit"
    >
        <div class="grid items-start gap-4 sm:grid-cols-2">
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
                label="Tax ID"
                :error="form.errors.tax_id"
            >
                <input
                    v-bind="field"
                    v-model="form.tax_id"
                    required
                    maxlength="64"
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Currency"
                :hint="
                    vendor?.is_currency_locked
                        ? 'Fixed because the vendor has products.'
                        : undefined
                "
                :error="form.errors.currency"
            >
                <select
                    v-bind="field"
                    v-model="form.currency"
                    required
                    :disabled="vendor?.is_currency_locked"
                >
                    <option v-for="currency in currencies" :key="currency">
                        {{ currency }}
                    </option>
                </select>
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Slug"
                hint="Lowercase letters, numbers and dashes."
                :error="form.errors.slug"
            >
                <input
                    v-bind="field"
                    v-model="form.slug"
                    required
                    maxlength="160"
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="VAT rate (%)"
                :error="form.errors.default_tax_rate_bps"
            >
                <DecimalInput
                    v-bind="field"
                    v-model="form.default_tax_rate_bps"
                    required
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Payment terms (days)"
                :error="form.errors.default_payment_terms_days"
            >
                <input
                    v-bind="field"
                    v-model.number="form.default_payment_terms_days"
                    type="number"
                    min="1"
                    max="365"
                    step="1"
                    required
                />
            </FormField>
        </div>

        <AddressFields v-model="form.billing_address" :errors="form.errors" />

        <label class="flex items-center gap-2 text-sm">
            <input v-model="form.is_active" type="checkbox" class="size-4" />
            Active: buyers can order from this vendor
        </label>

        <div class="flex justify-end gap-2">
            <Link :href="index.url()" :class="secondaryButton">Cancel</Link>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ vendor ? 'Save vendor' : 'Create vendor' }}
            </button>
        </div>
    </form>
</template>
