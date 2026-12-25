<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { textLink } from '@/components/controls';
import CreditExposureBar from '@/components/CreditExposureBar.vue';
import DataTable from '@/components/DataTable.vue';
import ExpiryCountdown from '@/components/ExpiryCountdown.vue';
import { formatDateTime } from '@/composables/dates';
import { useMoney } from '@/composables/useMoney';
import { auditLogs } from '@/routes/admin';
import { edit as editCompany } from '@/routes/admin/companies';
import { index as invoices } from '@/routes/invoices';
import { index as orders, show as showOrder } from '@/routes/orders';
import { index as quotes } from '@/routes/quotes';
import type {
    CreditExposure,
    InvoiceStatus,
    OrderStatus,
    QuoteStatus,
} from '@/types/domain';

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
    orderCounts: Partial<Record<OrderStatus, number>> | null;
    invoiceCounts: Partial<Record<InvoiceStatus, number>> | null;
    /** Null unless the user works for a vendor. */
    awaitingOrders:
        | {
              id: number;
              number: string;
              company: string;
              currency: string;
              total_cents: number;
              hold_expires_at: string | null;
          }[]
        | null;
    lowStock:
        | { id: number; sku: string; name: string; available: number }[]
        | null;
    activeTotals: { vendors: number; companies: number; users: number } | null;
    /** The rest is null unless the user is a finance admin. */
    billing:
        | { currency: string; billed_cents: number; overdue_cents: number }[]
        | null;
    nearCreditLimit:
        | {
              id: number;
              name: string;
              currency: string;
              credit_limit_cents: number;
              exposure_cents: number;
          }[]
        | null;
    recentEvents:
        | {
              id: number;
              event: string;
              auditable_type: string;
              auditable_id: number;
              actor: string | null;
              created_at: string;
          }[]
        | null;
}>();

const { formatBps, formatMoney } = useMoney();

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

function ordersWith(status: OrderStatus, label: string): Fact {
    return {
        label,
        value: String(props.orderCounts?.[status] ?? 0),
        href: orders.url({ query: { status } }),
    };
}

function invoicesWith(status: InvoiceStatus, label: string): Fact {
    return {
        label,
        value: String(props.invoiceCounts?.[status] ?? 0),
        href: invoices.url({ query: { status } }),
    };
}

/** Work first, then the terms of the account. */
const factRows = computed<Fact[][]>(() => {
    const { company, vendor, activeTotals } = props;

    if (company) {
        return [
            [
                quotesWith('draft', 'Draft quotes'),
                quotesWith('approved', 'Approved quotes'),
                ordersWith('pending_confirmation', 'Pending orders'),
                ordersWith('confirmed', 'Confirmed orders'),
            ],
            [
                invoicesWith('issued', 'Unpaid invoices'),
                invoicesWith('overdue', 'Overdue invoices'),
                {
                    label: 'Quote approval',
                    value: company.auto_approve_within_credit
                        ? 'Automatic within credit limit'
                        : 'Reviewed by vendor',
                },
            ],
        ];
    }

    if (vendor) {
        return [
            [
                quotesWith('submitted', 'Quotes to review'),
                ordersWith('pending_confirmation', 'Orders to confirm'),
                ordersWith('confirmed', 'Orders to ship'),
                ordersWith('partially_fulfilled', 'Partly shipped orders'),
            ],
            [
                { label: 'Billing currency', value: vendor.currency },
                {
                    label: 'VAT rate',
                    value: formatBps(vendor.default_tax_rate_bps),
                },
                {
                    label: 'Payment terms',
                    value: `${vendor.default_payment_terms_days} days`,
                },
            ],
        ];
    }

    if (activeTotals) {
        return [
            [
                {
                    label: 'Active vendors',
                    value: String(activeTotals.vendors),
                },
                {
                    label: 'Active companies',
                    value: String(activeTotals.companies),
                },
                { label: 'Active users', value: String(activeTotals.users) },
            ],
            ...(props.billing ?? []).map((totals) => [
                {
                    label: `Billed in ${totals.currency}`,
                    value: formatMoney(totals.billed_cents, totals.currency),
                    href: invoices.url(),
                },
                {
                    label: `Overdue in ${totals.currency}`,
                    value: formatMoney(totals.overdue_cents, totals.currency),
                    href: invoices.url({ query: { status: 'overdue' } }),
                },
            ]),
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
        v-for="(facts, row) in factRows"
        :key="row"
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

    <div
        v-if="awaitingOrders && lowStock"
        class="mt-6 grid items-start gap-6 xl:grid-cols-2"
    >
        <section>
            <h2 class="mb-3 font-semibold">Waiting for your confirmation</h2>
            <DataTable
                caption="Orders waiting for confirmation"
                :is-empty="awaitingOrders.length === 0"
                empty-text="No orders are waiting."
            >
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col" class="text-right">Total</th>
                        <th scope="col">Stock hold ends</th>
                    </tr>
                </thead>
                <tbody class="align-top">
                    <tr v-for="order in awaitingOrders" :key="order.id">
                        <td>
                            <Link
                                :href="showOrder.url(order.id)"
                                :class="textLink"
                                class="whitespace-nowrap"
                                >{{ order.number }}</Link
                            >
                            <p class="text-slate-600">{{ order.company }}</p>
                        </td>
                        <td class="text-right whitespace-nowrap tabular-nums">
                            {{ formatMoney(order.total_cents, order.currency) }}
                        </td>
                        <td class="whitespace-nowrap">
                            <ExpiryCountdown
                                v-if="order.hold_expires_at"
                                :expires-at="order.hold_expires_at"
                            />
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </section>
        <section>
            <h2 class="mb-3 font-semibold">Low on stock</h2>
            <DataTable
                caption="Products low on stock"
                :is-empty="lowStock.length === 0"
                empty-text="Every product has enough stock."
            >
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col" class="text-right">Available</th>
                    </tr>
                </thead>
                <tbody class="align-top">
                    <tr v-for="product in lowStock" :key="product.id">
                        <td>
                            <p class="font-medium">{{ product.name }}</p>
                            <p class="font-mono text-xs">{{ product.sku }}</p>
                        </td>
                        <td class="text-right tabular-nums">
                            {{ product.available }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </section>
    </div>

    <div
        v-if="nearCreditLimit && recentEvents"
        class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]"
    >
        <section>
            <h2 class="mb-3 font-semibold">Close to the credit limit</h2>
            <DataTable
                caption="Companies close to their credit limit"
                :is-empty="nearCreditLimit.length === 0"
                empty-text="No company has used most of its credit."
            >
                <thead>
                    <tr>
                        <th scope="col">Company</th>
                        <th scope="col" class="text-right">Used</th>
                        <th scope="col" class="text-right">Limit</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in nearCreditLimit" :key="row.id">
                        <td>
                            <Link
                                :href="editCompany.url(row.id)"
                                :class="textLink"
                                >{{ row.name }}</Link
                            >
                        </td>
                        <td class="text-right tabular-nums">
                            {{ formatMoney(row.exposure_cents, row.currency) }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{
                                formatMoney(
                                    row.credit_limit_cents,
                                    row.currency,
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </section>
        <section>
            <div class="mb-3 flex items-baseline justify-between gap-4">
                <h2 class="font-semibold">Recent audit events</h2>
                <Link :href="auditLogs.url()" :class="textLink" class="text-sm"
                    >Open audit log</Link
                >
            </div>
            <DataTable
                caption="Recent audit events"
                :is-empty="recentEvents.length === 0"
                empty-text="Nothing has happened yet."
            >
                <thead>
                    <tr>
                        <th scope="col">Event</th>
                        <th scope="col">Actor</th>
                        <th scope="col">Time (UTC)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="event in recentEvents" :key="event.id">
                        <td class="font-mono text-xs">{{ event.event }}</td>
                        <td>{{ event.actor ?? 'System' }}</td>
                        <td class="whitespace-nowrap tabular-nums">
                            {{ formatDateTime(event.created_at) }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>
        </section>
    </div>
</template>
