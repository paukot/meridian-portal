<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useMoney } from '@/composables/useMoney';

const props = defineProps<{
    company: {
        name: string;
        currency: string;
        credit_limit_cents: number;
        auto_approve_within_credit: boolean;
    } | null;
    vendor: {
        name: string;
        currency: string;
        default_tax_rate_bps: number;
        default_payment_terms_days: number;
    } | null;
    activeTotals: { vendors: number; companies: number; users: number } | null;
}>();

const { formatMoney, formatBps } = useMoney();

const heading = computed(
    () => props.company?.name ?? props.vendor?.name ?? 'Meridian',
);

const facts = computed<{ label: string; value: string }[]>(() => {
    const { company, vendor, activeTotals } = props;

    if (company) {
        return [
            {
                label: 'Credit limit',
                // A limit of 0 means no cap is enforced (ADR-010).
                value:
                    company.credit_limit_cents === 0
                        ? 'Unlimited'
                        : formatMoney(
                              company.credit_limit_cents,
                              company.currency,
                          ),
            },
            { label: 'Trading currency', value: company.currency },
            {
                label: 'Quote approval',
                value: company.auto_approve_within_credit
                    ? 'Automatic within credit limit'
                    : 'Reviewed by vendor',
            },
        ];
    }

    if (vendor) {
        return [
            { label: 'Billing currency', value: vendor.currency },
            {
                label: 'VAT rate',
                value: formatBps(vendor.default_tax_rate_bps),
            },
            {
                label: 'Payment terms',
                value: `${vendor.default_payment_terms_days} days`,
            },
        ];
    }

    if (activeTotals) {
        return [
            { label: 'Active vendors', value: String(activeTotals.vendors) },
            {
                label: 'Active companies',
                value: String(activeTotals.companies),
            },
            { label: 'Active users', value: String(activeTotals.users) },
        ];
    }

    return [];
});
</script>

<template>
    <Head title="Dashboard" />

    <h1 class="text-2xl font-semibold tracking-tight">{{ heading }}</h1>

    <dl
        class="mt-6 grid divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white sm:grid-cols-3 sm:divide-x sm:divide-y-0"
    >
        <div v-for="fact in facts" :key="fact.label" class="p-5">
            <dt class="text-sm text-slate-600">{{ fact.label }}</dt>
            <dd class="mt-1 text-lg font-semibold tabular-nums">
                {{ fact.value }}
            </dd>
        </div>
    </dl>
</template>
