<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import AddressFields from '@/components/AddressFields.vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import CreditExposureBar from '@/components/CreditExposureBar.vue';
import DecimalInput from '@/components/DecimalInput.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { index, store, update } from '@/routes/admin/companies';
import type { BillingAddress, CreditExposure } from '@/types/domain';

const props = defineProps<{
    company: {
        id: number;
        name: string;
        tax_id: string;
        currency: string;
        credit_limit_cents: number;
        auto_approve_within_credit: boolean;
        billing_address: BillingAddress;
        is_active: boolean;
        is_currency_locked: boolean;
    } | null;
    /** Null for a new company. */
    credit: CreditExposure | null;
    currencies: string[];
}>();

const form = useForm({
    name: props.company?.name ?? '',
    tax_id: props.company?.tax_id ?? '',
    currency: props.company?.currency ?? props.currencies[0] ?? '',
    credit_limit_cents: (props.company?.credit_limit_cents ?? 0) as
        | number
        | null,
    auto_approve_within_credit:
        props.company?.auto_approve_within_credit ?? false,
    billing_address: {
        street: props.company?.billing_address.street ?? '',
        city: props.company?.billing_address.city ?? '',
        postal_code: props.company?.billing_address.postal_code ?? '',
        country: props.company?.billing_address.country ?? '',
    },
    is_active: props.company?.is_active ?? true,
});

function submit(): void {
    if (props.company) {
        form.put(update.url(props.company.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <PageHeader :title="company ? company.name : 'New company'" />

    <section
        v-if="company && credit"
        class="mb-6 max-w-2xl rounded-lg border border-slate-200 bg-white p-6"
    >
        <h2 class="mb-3 font-semibold">Credit exposure</h2>
        <CreditExposureBar :credit="credit" :currency="company.currency" />
    </section>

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
                    company?.is_currency_locked
                        ? 'Fixed because the company has quotes or orders.'
                        : undefined
                "
                :error="form.errors.currency"
            >
                <select
                    v-bind="field"
                    v-model="form.currency"
                    required
                    :disabled="company?.is_currency_locked"
                >
                    <option v-for="currency in currencies" :key="currency">
                        {{ currency }}
                    </option>
                </select>
            </FormField>
            <FormField
                v-slot="{ field }"
                :label="`Credit limit (${form.currency})`"
                hint="0 means unlimited."
                :error="form.errors.credit_limit_cents"
            >
                <DecimalInput
                    v-bind="field"
                    v-model="form.credit_limit_cents"
                    required
                />
            </FormField>
        </div>

        <AddressFields v-model="form.billing_address" :errors="form.errors" />

        <label class="flex items-center gap-2 text-sm">
            <input
                v-model="form.auto_approve_within_credit"
                type="checkbox"
                class="size-4"
            />
            Approve quotes automatically while they fit the credit limit
        </label>
        <label class="flex items-center gap-2 text-sm">
            <input v-model="form.is_active" type="checkbox" class="size-4" />
            Active: this company can place quotes and orders
        </label>

        <div class="flex justify-end gap-2">
            <Link :href="index.url()" :class="secondaryButton">Cancel</Link>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ company ? 'Save company' : 'Create company' }}
            </button>
        </div>
    </form>
</template>
