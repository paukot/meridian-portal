<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { textLink } from '@/components/controls';
import CreditExposureBar from '@/components/CreditExposureBar.vue';
import { useMoney } from '@/composables/useMoney';
import { index as quotes } from '@/routes/quotes';
import type { CreditExposure, QuoteStatus } from '@/types/domain';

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
    credit: CreditExposure | null;
    quoteCounts: Partial<Record<QuoteStatus, number>> | null;
    activeTotals: { vendors: number; companies: number; users: number } | null;
}>();

const { formatBps } = useMoney();

const heading = computed(
    () => props.company?.name ?? props.vendor?.name ?? 'Meridian',
);

interface Fact {
    label: string;
    value: string;
    href?: string;
}

function quotesWith(status: QuoteStatus, label: string): Fact {
    return {
        label,
        value: String(props.quoteCounts?.[status] ?? 0),
        href: quotes.url({ query: { status } }),
    };
}

const facts = computed<Fact[]>(() => {
    const { company, vendor, activeTotals } = props;

    if (company) {
        return [
            quotesWith('draft', 'Draft quotes'),
            quotesWith('approved', 'Approved quotes'),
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
            quotesWith('submitted', 'Quotes to review'),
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

    <section
        v-if="company && credit"
        class="mt-6 rounded-lg border border-slate-200 bg-white p-5"
    >
        <h2 class="mb-3 text-sm text-slate-600">Credit</h2>
        <CreditExposureBar :credit="credit" :currency="company.currency" />
    </section>

    <dl
        class="mt-6 grid divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white sm:auto-cols-fr sm:grid-flow-col sm:divide-x sm:divide-y-0"
    >
        <div v-for="fact in facts" :key="fact.label" class="p-5">
            <dt class="text-sm text-slate-600">{{ fact.label }}</dt>
            <dd class="mt-1 text-lg font-semibold tabular-nums">
                <Link
                    v-if="fact.href"
                    :href="fact.href"
                    :class="textLink"
                    :aria-label="`${fact.value} ${fact.label}`"
                    >{{ fact.value }}</Link
                >
                <template v-else>{{ fact.value }}</template>
            </dd>
        </div>
    </dl>
</template>
