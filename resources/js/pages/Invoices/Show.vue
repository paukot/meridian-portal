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
import DocumentTotals from '@/components/DocumentTotals.vue';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDate } from '@/composables/dates';
import { usePolling } from '@/composables/polling';
import { download, markPaid, voidMethod } from '@/routes/invoices';
import { show as showOrder } from '@/routes/orders';
import type {
    InvoiceStatus,
    Option,
    OrderStatus,
    TimelineEntry,
} from '@/types/domain';

type Party = Option & { tax_id: string };

const props = defineProps<{
    invoice: {
        id: number;
        invoice_number: string;
        status: InvoiceStatus;
        currency: string;
        tax_rate_bps: number;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        void_reason: string | null;
        has_pdf: boolean;
        company: Party;
        vendor: Party;
        order: {
            id: number;
            number: string;
            status: OrderStatus;
            placed_by: string;
        };
        issued_at: string | null;
        due_at: string | null;
        paid_at: string | null;
        voided_at: string | null;
    };
    can: Record<'markPaid' | 'void', boolean>;
    timeline: TimelineEntry[];
}>();

const isPaying = ref(false);
const isVoidOpen = ref(false);
const voiding = useForm({ void_reason: '' });

const isGenerating = computed(() => props.invoice.status === 'generating');

const dates = computed(() =>
    (
        [
            ['Issued', props.invoice.issued_at],
            ['Due', props.invoice.due_at],
            ['Paid', props.invoice.paid_at],
            ['Voided', props.invoice.voided_at],
        ] as const
    ).flatMap(([label, date]) =>
        date ? [{ label, date: formatDate(date) }] : [],
    ),
);

usePolling(['invoice', 'can', 'timeline'], () => isGenerating.value);

function payInvoice(): void {
    router.post(
        markPaid.url(props.invoice.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (isPaying.value = true),
            onFinish: () => (isPaying.value = false),
        },
    );
}

function voidInvoice(): void {
    voiding.post(voidMethod.url(props.invoice.id), {
        preserveScroll: true,
        onSuccess: () => (isVoidOpen.value = false),
    });
}
</script>

<template>
    <PageHeader
        :title="invoice.invoice_number"
        title-test-id="invoice-number"
        :description="`${invoice.vendor.name} to ${invoice.company.name}`"
    >
        <div class="flex flex-wrap gap-2">
            <button
                v-if="can.void"
                type="button"
                :class="dangerButton"
                data-testid="invoice-void-btn"
                @click="isVoidOpen = true"
            >
                Void invoice
            </button>
            <button
                v-if="can.markPaid"
                type="button"
                :class="secondaryButton"
                :disabled="isPaying"
                data-testid="invoice-mark-paid-btn"
                @click="payInvoice"
            >
                Mark paid
            </button>
            <a
                v-if="invoice.has_pdf"
                :href="download.url(invoice.id)"
                :class="primaryButton"
                data-testid="invoice-download-btn"
                >Download PDF</a
            >
            <button
                v-else-if="isGenerating"
                type="button"
                :class="primaryButton"
                disabled
                data-testid="invoice-download-btn"
            >
                Preparing PDF…
            </button>
        </div>
    </PageHeader>

    <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
        <StatusBadge
            :status="invoice.status"
            data-testid="invoice-status-badge"
        />
        <Link :href="showOrder.url(invoice.order.id)" :class="textLink"
            >For order {{ invoice.order.number }}</Link
        >
        <span class="text-slate-600"
            >Ordered by {{ invoice.order.placed_by }}</span
        >
    </div>

    <section
        v-if="invoice.void_reason"
        class="mb-6 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
    >
        <h2 class="font-semibold">Why this invoice was voided</h2>
        <p class="whitespace-pre-line">{{ invoice.void_reason }}</p>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div
            class="flex min-w-0 flex-col gap-6 rounded-lg border border-slate-200 bg-white p-5"
        >
            <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-slate-600">From</dt>
                    <dd class="font-medium">{{ invoice.vendor.name }}</dd>
                    <dd>Tax ID {{ invoice.vendor.tax_id }}</dd>
                </div>
                <div>
                    <dt class="text-slate-600">Bill to</dt>
                    <dd class="font-medium">{{ invoice.company.name }}</dd>
                    <dd>Tax ID {{ invoice.company.tax_id }}</dd>
                </div>
                <div v-for="entry in dates" :key="entry.label">
                    <dt class="text-slate-600">{{ entry.label }}</dt>
                    <dd class="font-medium tabular-nums">{{ entry.date }}</dd>
                </div>
            </dl>
            <DocumentTotals :document="invoice" total-test-id="invoice-total" />
        </div>
        <AuditTimeline :entries="timeline" />
    </div>

    <ModalDialog
        v-model:open="isVoidOpen"
        :title="`Void ${invoice.invoice_number}?`"
    >
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="voidInvoice">
            <p class="text-sm text-slate-600">
                The company no longer owes this amount, and the rest of the
                order cannot be shipped. It cannot be undone.
            </p>
            <FormField
                v-slot="{ field }"
                label="Reason"
                hint="The other company sees this."
                :error="voiding.errors.void_reason"
            >
                <textarea
                    v-bind="field"
                    v-model="voiding.void_reason"
                    rows="3"
                    maxlength="1000"
                    required
                />
            </FormField>
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="isVoidOpen = false"
                >
                    Keep invoice
                </button>
                <button
                    type="submit"
                    :class="dangerButton"
                    :disabled="voiding.processing"
                >
                    Void invoice
                </button>
            </div>
        </form>
    </ModalDialog>
</template>
