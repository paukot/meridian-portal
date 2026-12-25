<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuditTimeline from '@/components/AuditTimeline.vue';
import {
    dangerButton,
    primaryButton,
    secondaryButton,
} from '@/components/controls';
import CreditExposureBar from '@/components/CreditExposureBar.vue';
import DataTable from '@/components/DataTable.vue';
import ExpiryCountdown from '@/components/ExpiryCountdown.vue';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import PageHeader from '@/components/PageHeader.vue';
import PricingSourceBadge from '@/components/PricingSourceBadge.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import ToneBadge from '@/components/ToneBadge.vue';
import { useMoney } from '@/composables/useMoney';
import {
    approve,
    destroy,
    edit,
    reject,
    submit as submitQuote,
} from '@/routes/quotes';
import type {
    CreditExposure,
    Option,
    PricingSource,
    QuoteStatus,
    TimelineEntry,
} from '@/types/domain';

const props = defineProps<{
    quote: {
        id: number;
        number: string;
        status: QuoteStatus;
        currency: string;
        tax_rate_bps: number;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
        notes: string | null;
        rejection_reason: string | null;
        auto_approved: boolean;
        company: Option;
        vendor: Option;
        created_by: string;
        reviewed_by: string | null;
        expires_at: string | null;
        items: {
            id: number;
            sku_snapshot: string;
            name_snapshot: string;
            quantity: number;
            unit_price_cents: number;
            pricing_source: PricingSource;
            line_total_cents: number;
        }[];
    };
    /** Null once the quote can no longer add to the exposure. */
    credit:
        | (CreditExposure & {
              projected_cents: number;
              is_over_limit: boolean;
          })
        | null;
    can: Record<'update' | 'delete' | 'submit' | 'approve' | 'reject', boolean>;
    timeline: TimelineEntry[];
}>();

const { formatMoney, formatBps } = useMoney();

const isBusy = ref(false);
const isDeleteOpen = ref(false);
const isRejectOpen = ref(false);
const rejection = useForm({ rejection_reason: '' });

function post(url: string): void {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            onStart: () => (isBusy.value = true),
            onFinish: () => (isBusy.value = false),
        },
    );
}

function rejectQuote(): void {
    rejection.post(reject.url(props.quote.id), {
        preserveScroll: true,
        onSuccess: () => (isRejectOpen.value = false),
    });
}
</script>

<template>
    <PageHeader
        :title="quote.number"
        title-test-id="quote-number"
        :description="`${quote.company.name} to ${quote.vendor.name}`"
    >
        <div class="flex flex-wrap gap-2">
            <button
                v-if="can.delete"
                type="button"
                :class="dangerButton"
                @click="isDeleteOpen = true"
            >
                Delete draft
            </button>
            <Link
                v-if="can.update"
                :href="edit.url(quote.id)"
                :class="secondaryButton"
                >Edit draft</Link
            >
            <button
                v-if="can.submit"
                type="button"
                :class="primaryButton"
                :disabled="isBusy"
                data-testid="quote-submit-btn"
                @click="post(submitQuote.url(quote.id))"
            >
                Submit quote
            </button>
            <button
                v-if="can.reject"
                type="button"
                :class="dangerButton"
                data-testid="quote-reject-btn"
                @click="isRejectOpen = true"
            >
                Reject
            </button>
            <button
                v-if="can.approve"
                type="button"
                :class="primaryButton"
                :disabled="isBusy"
                data-testid="quote-approve-btn"
                @click="post(approve.url(quote.id))"
            >
                Approve quote
            </button>
        </div>
    </PageHeader>

    <div class="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
        <StatusBadge :status="quote.status" data-testid="quote-status-badge" />
        <ToneBadge v-if="quote.auto_approved" tone="blue">
            Auto-Approved
        </ToneBadge>
        <span v-if="quote.status === 'approved' && quote.expires_at">
            Expires <ExpiryCountdown :expires-at="quote.expires_at" />
        </span>
        <span class="text-slate-600">
            Requested by {{ quote.created_by
            }}{{
                quote.reviewed_by ? `, reviewed by ${quote.reviewed_by}` : ''
            }}
        </span>
    </div>

    <p
        v-if="credit?.is_over_limit"
        class="mb-6 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
        data-testid="quote-credit-warning"
    >
        <strong>Over Credit Limit.</strong>
        This quote would bring {{ quote.company.name }} to
        {{ formatMoney(credit.projected_cents, quote.currency) }}, above the
        limit of {{ formatMoney(credit.limit_cents, quote.currency) }}.
    </p>

    <section
        v-if="quote.rejection_reason"
        class="mb-6 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
    >
        <h2 class="font-semibold">Why the vendor rejected this quote</h2>
        <p class="whitespace-pre-line" data-testid="quote-rejection-reason">
            {{ quote.rejection_reason }}
        </p>
    </section>

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-6">
            <DataTable
                caption="Products"
                :is-empty="quote.items.length === 0"
                empty-text="This draft has no products."
            >
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col" class="text-right">Quantity</th>
                        <th scope="col" class="text-right">Unit price</th>
                        <th scope="col" class="text-right">Line total</th>
                    </tr>
                </thead>
                <tbody class="align-top">
                    <tr v-for="item in quote.items" :key="item.id">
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
                            <p>
                                {{
                                    formatMoney(
                                        item.unit_price_cents,
                                        quote.currency,
                                    )
                                }}
                            </p>
                            <PricingSourceBadge :source="item.pricing_source" />
                        </td>
                        <td class="text-right tabular-nums">
                            {{
                                formatMoney(
                                    item.line_total_cents,
                                    quote.currency,
                                )
                            }}
                        </td>
                    </tr>
                </tbody>
            </DataTable>

            <dl
                class="ml-auto grid w-full max-w-xs grid-cols-[1fr_auto] gap-x-6 gap-y-2 px-3 text-sm tabular-nums [&_dd]:text-right"
            >
                <dt class="text-slate-600">Subtotal</dt>
                <dd>{{ formatMoney(quote.subtotal_cents, quote.currency) }}</dd>
                <dt class="text-slate-600">
                    VAT ({{ formatBps(quote.tax_rate_bps) }})
                </dt>
                <dd>{{ formatMoney(quote.tax_cents, quote.currency) }}</dd>
                <dt class="text-base font-semibold">Total</dt>
                <dd class="text-base font-semibold" data-testid="quote-total">
                    {{ formatMoney(quote.total_cents, quote.currency) }}
                </dd>
            </dl>

            <section v-if="quote.notes">
                <h2 class="font-semibold">Notes</h2>
                <p class="mt-1 text-sm whitespace-pre-line">
                    {{ quote.notes }}
                </p>
            </section>
        </div>

        <div class="flex flex-col gap-6">
            <section
                v-if="credit"
                class="rounded-lg border border-slate-200 bg-white p-4"
            >
                <h2 class="mb-3 font-semibold">
                    Credit of {{ quote.company.name }}
                </h2>
                <CreditExposureBar
                    :credit="credit"
                    :currency="quote.currency"
                />
                <p class="mt-3 border-t border-slate-200 pt-3 text-sm">
                    With this quote:
                    <span class="font-semibold tabular-nums">{{
                        formatMoney(credit.projected_cents, quote.currency)
                    }}</span>
                </p>
            </section>
            <AuditTimeline :entries="timeline" />
        </div>
    </div>

    <ModalDialog v-model:open="isDeleteOpen" :title="`Delete ${quote.number}?`">
        <p class="mt-2 text-sm text-slate-600">
            The draft and its products are removed for good.
        </p>
        <div class="mt-6 flex justify-end gap-2">
            <button
                type="button"
                :class="secondaryButton"
                @click="isDeleteOpen = false"
            >
                Cancel
            </button>
            <button
                type="button"
                :class="dangerButton"
                @click="router.delete(destroy.url(quote.id))"
            >
                Delete draft
            </button>
        </div>
    </ModalDialog>

    <ModalDialog v-model:open="isRejectOpen" :title="`Reject ${quote.number}?`">
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="rejectQuote">
            <FormField
                v-slot="{ field }"
                label="Reason"
                hint="The buyer sees this."
                :error="rejection.errors.rejection_reason"
            >
                <textarea
                    v-bind="field"
                    v-model="rejection.rejection_reason"
                    rows="3"
                    required
                    maxlength="1000"
                />
            </FormField>
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="isRejectOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    :class="dangerButton"
                    :disabled="rejection.processing"
                >
                    Reject quote
                </button>
            </div>
        </form>
    </ModalDialog>
</template>
