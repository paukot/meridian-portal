<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AuditTimeline from '@/components/AuditTimeline.vue';
import {
    dangerButton,
    primaryButton,
    secondaryButton,
    textLink,
} from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import DocumentTotals from '@/components/DocumentTotals.vue';
import ExpiryCountdown from '@/components/ExpiryCountdown.vue';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import PricingSourceBadge from '@/components/PricingSourceBadge.vue';
import ShipmentDialog from '@/components/ShipmentDialog.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate, formatDateTime } from '@/composables/dates';
import { usePolling } from '@/composables/polling';
import { useMoney } from '@/composables/useMoney';
import { download, show as showInvoice } from '@/routes/invoices';
import { cancel, confirm } from '@/routes/orders';
import { show as showQuote } from '@/routes/quotes';
import type {
    InvoiceStatus,
    Option,
    OrderStatus,
    PricingSource,
    ReservationStatus,
    TimelineEntry,
} from '@/types/domain';

const props = defineProps<{
    order: {
        id: number;
        number: string;
        status: OrderStatus;
        currency: string;
        tax_rate_bps: number;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        notes: string | null;
        cancellation_reason: string | null;
        company: Option;
        vendor: Option;
        quote: { id: number; number: string } | null;
        placed_by: string;
        /** Null for orders from a quote, which need no confirmation. */
        confirmed_by: string | null;
        hold_expires_at: string | null;
        items: {
            id: number;
            sku_snapshot: string;
            name_snapshot: string;
            quantity: number;
            fulfilled_quantity: number;
            unit_price_cents: number;
            pricing_source: PricingSource;
            line_total_cents: number;
            reservation_status: ReservationStatus | null;
        }[];
        invoice: {
            id: number;
            invoice_number: string;
            status: InvoiceStatus;
            total_cents: number;
            due_at: string | null;
            has_pdf: boolean;
        } | null;
        shipments: {
            id: number;
            number: string;
            carrier: string | null;
            tracking_number: string | null;
            notes: string | null;
            shipped_by: string;
            shipped_at: string;
            items: { sku: string; quantity: number }[];
        }[];
    };
    can: Record<'confirm' | 'ship' | 'cancel', boolean>;
    timeline: TimelineEntry[];
}>();

const { formatMoney } = useMoney();

const isConfirming = ref(false);
const isCancelOpen = ref(false);
const isShipOpen = ref(false);
const cancellation = useForm({ cancellation_reason: '' });

usePolling(
    ['order', 'can', 'timeline'],
    () => props.order.invoice?.status === 'generating',
);

const openItems = computed(() =>
    props.order.items
        .map((item) => ({
            ...item,
            remaining: item.quantity - item.fulfilled_quantity,
        }))
        .filter((item) => item.remaining > 0),
);

function confirmOrder(): void {
    router.post(
        confirm.url(props.order.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (isConfirming.value = true),
            onFinish: () => (isConfirming.value = false),
        },
    );
}

function cancelOrder(): void {
    cancellation.post(cancel.url(props.order.id), {
        preserveScroll: true,
        onSuccess: () => (isCancelOpen.value = false),
    });
}
</script>

<template>
    <PageHeader
        :title="order.number"
        title-test-id="order-number"
        :description="`${order.company.name} to ${order.vendor.name}`"
    >
        <div class="flex flex-wrap gap-2">
            <button
                v-if="can.cancel"
                type="button"
                :class="dangerButton"
                data-testid="order-cancel-btn"
                @click="isCancelOpen = true"
            >
                Cancel order
            </button>
            <button
                v-if="can.confirm"
                type="button"
                :class="primaryButton"
                :disabled="isConfirming"
                data-testid="order-confirm-btn"
                @click="confirmOrder"
            >
                Confirm order
            </button>
            <button
                v-if="can.ship"
                type="button"
                :class="primaryButton"
                data-testid="order-ship-btn"
                @click="isShipOpen = true"
            >
                Create shipment
            </button>
        </div>
    </PageHeader>

    <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
        <StatusBadge :status="order.status" data-testid="order-status-badge" />
        <span v-if="order.hold_expires_at">
            Stock hold ends
            <ExpiryCountdown :expires-at="order.hold_expires_at" />
        </span>
        <Link
            v-if="order.quote"
            :href="showQuote.url(order.quote.id)"
            :class="textLink"
            >From quote {{ order.quote.number }}</Link
        >
        <span class="text-slate-600">
            Placed by {{ order.placed_by
            }}{{
                order.confirmed_by ? `, confirmed by ${order.confirmed_by}` : ''
            }}
        </span>
    </div>

    <section
        v-if="order.cancellation_reason"
        class="mb-6 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
    >
        <h2 class="font-semibold">Why this order was cancelled</h2>
        <p class="whitespace-pre-line">{{ order.cancellation_reason }}</p>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-6">
            <DataTable
                caption="Products"
                :is-empty="order.items.length === 0"
                empty-text="This order has no products."
            >
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col" class="text-right">Ordered</th>
                        <th scope="col" class="text-right">Fulfilled</th>
                        <th scope="col" class="text-right">Remaining</th>
                        <th scope="col">Stock</th>
                        <th scope="col" class="text-right">Unit price</th>
                        <th scope="col" class="text-right">Line total</th>
                    </tr>
                </thead>
                <tbody class="align-top">
                    <tr
                        v-for="item in order.items"
                        :key="item.id"
                        :data-testid="`order-item-${item.sku_snapshot}`"
                    >
                        <td>
                            <p class="font-medium">{{ item.name_snapshot }}</p>
                            <p class="font-mono text-xs">
                                {{ item.sku_snapshot }}
                            </p>
                        </td>
                        <td class="text-right tabular-nums">
                            {{ item.quantity }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ item.fulfilled_quantity }}
                        </td>
                        <td class="text-right tabular-nums">
                            {{ item.quantity - item.fulfilled_quantity }}
                        </td>
                        <td>
                            <StatusBadge
                                v-if="item.reservation_status"
                                :status="item.reservation_status"
                            />
                        </td>
                        <td class="text-right tabular-nums">
                            <p>
                                {{
                                    formatMoney(
                                        item.unit_price_cents,
                                        order.currency,
                                    )
                                }}
                            </p>
                            <PricingSourceBadge :source="item.pricing_source" />
                        </td>
                        <td class="text-right tabular-nums">
                            {{
                                formatMoney(
                                    item.line_total_cents,
                                    order.currency,
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>

            <DocumentTotals :document="order" total-test-id="order-total" />

            <section v-if="order.notes">
                <h2 class="font-semibold">Notes</h2>
                <p class="mt-1 text-sm whitespace-pre-line">
                    {{ order.notes }}
                </p>
            </section>

            <section v-if="order.shipments.length > 0">
                <h2 class="mb-3 font-semibold">Shipments</h2>
                <ul
                    class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white"
                >
                    <li
                        v-for="shipment in order.shipments"
                        :key="shipment.id"
                        class="p-4 text-sm"
                        data-testid="order-shipment"
                    >
                        <p class="font-medium">{{ shipment.number }}</p>
                        <p class="text-slate-600">
                            {{ formatDateTime(shipment.shipped_at) }} UTC by
                            {{ shipment.shipped_by }}
                        </p>
                        <p v-if="shipment.carrier || shipment.tracking_number">
                            {{
                                [shipment.carrier, shipment.tracking_number]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                        <ul class="mt-2 tabular-nums">
                            <li v-for="item in shipment.items" :key="item.sku">
                                {{ item.quantity }} ×
                                <span class="font-mono text-xs">{{
                                    item.sku
                                }}</span>
                            </li>
                        </ul>
                        <p v-if="shipment.notes" class="mt-2">
                            {{ shipment.notes }}
                        </p>
                    </li>
                </ul>
            </section>
        </div>

        <div class="flex flex-col gap-6">
            <section
                v-if="order.invoice"
                class="rounded-lg border border-slate-200 bg-white p-4 text-sm"
                data-testid="order-invoice-card"
            >
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-semibold">
                        <Link
                            :href="showInvoice.url(order.invoice.id)"
                            :class="textLink"
                            >Invoice {{ order.invoice.invoice_number }}</Link
                        >
                    </h2>
                    <StatusBadge
                        :status="order.invoice.status"
                        data-testid="invoice-status-badge"
                    />
                </div>
                <p class="mt-2 tabular-nums">
                    {{ formatMoney(order.invoice.total_cents, order.currency)
                    }}{{
                        order.invoice.due_at
                            ? `, due ${formatDate(order.invoice.due_at)}`
                            : ''
                    }}
                </p>
                <p
                    v-if="order.invoice.status === 'generating'"
                    class="mt-3 text-slate-600"
                    role="status"
                >
                    Preparing the PDF…
                </p>
                <a
                    v-else-if="order.invoice.has_pdf"
                    :href="download.url(order.invoice.id)"
                    :class="secondaryButton"
                    class="mt-3"
                    data-testid="invoice-download-btn"
                    >Download PDF</a
                >
            </section>
            <AuditTimeline :entries="timeline" />
        </div>
    </div>

    <ShipmentDialog
        v-model:open="isShipOpen"
        :order-id="order.id"
        :items="openItems"
    />

    <ModalDialog v-model:open="isCancelOpen" :title="`Cancel ${order.number}?`">
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="cancelOrder">
            <p class="text-sm text-slate-600">
                This releases the stock{{
                    order.invoice ? ' and voids the invoice' : ''
                }}. It cannot be undone.
            </p>
            <FormField
                v-slot="{ field }"
                label="Reason (optional)"
                hint="The other company sees this."
                :error="cancellation.errors.cancellation_reason"
            >
                <textarea
                    v-bind="field"
                    v-model="cancellation.cancellation_reason"
                    rows="3"
                    maxlength="1000"
                />
            </FormField>
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="isCancelOpen = false"
                >
                    Keep order
                </button>
                <button
                    type="submit"
                    :class="dangerButton"
                    :disabled="cancellation.processing"
                >
                    Cancel order
                </button>
            </div>
        </form>
    </ModalDialog>
</template>
