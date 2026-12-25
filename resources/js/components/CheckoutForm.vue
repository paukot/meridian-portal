<script setup lang="ts">
import { primaryButton, secondaryButton } from '@/components/controls';
import CreditExposureBar from '@/components/CreditExposureBar.vue';
import LinesEditor from '@/components/LinesEditor.vue';
import type { CartItem } from '@/composables/draftCart';
import { useIdempotencyKey } from '@/composables/idempotencyKey';
import { useLinesForm } from '@/composables/linesForm';
import { useMoney } from '@/composables/useMoney';
import { store as placeOrder } from '@/routes/orders';
import { store as saveQuote } from '@/routes/quotes';
import type {
    CreditExposure,
    OrderableProduct,
    VendorTerms,
} from '@/types/domain';

const props = defineProps<{
    vendor: VendorTerms;
    products: OrderableProduct[];
    items: CartItem[];
    credit: CreditExposure;
    holdMinutes: number;
    /** A callback, not an event: this form is already unmounted when it runs. */
    afterSave: () => void;
}>();

const { formatMoney } = useMoney();
const form = useLinesForm(props.vendor.id, props.items);
const idempotencyKeyFor = useIdempotencyKey();

function isOverLimit(totalCents: number): boolean {
    return (
        props.credit.available_cents !== null &&
        props.credit.exposure_cents + totalCents > props.credit.limit_cents
    );
}

// A refusal also counts as a success here: it returns to this page with a message.
function post(
    url: string,
    savedPage: string,
    headers: Record<string, string> = {},
): void {
    form.post(url, {
        headers,
        onSuccess: (page) => {
            if (page.component === savedPage) {
                props.afterSave();
            }
        },
    });
}

function submit(): void {
    post(placeOrder.url(), 'Orders/Show', {
        'Idempotency-Key': idempotencyKeyFor(form.data()),
    });
}
</script>

<template>
    <LinesEditor
        v-slot="{ totalCents }"
        :form="form"
        :vendor="vendor"
        :products="products"
        @submit="submit"
    >
        <section class="border-t border-slate-200 pt-6">
            <h2 class="mb-3 font-semibold">Your credit</h2>
            <CreditExposureBar :credit="credit" :currency="vendor.currency" />
        </section>

        <div
            v-if="isOverLimit(totalCents)"
            role="alert"
            class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
            data-testid="credit-limit-alert"
        >
            <p class="min-w-0 flex-1 basis-64">
                <strong>Over your credit limit.</strong>
                This order would bring you to
                {{
                    formatMoney(
                        credit.exposure_cents + totalCents,
                        vendor.currency,
                    )
                }}, above the limit of
                {{ formatMoney(credit.limit_cents, vendor.currency) }}. The
                vendor can still approve it as a quote.
            </p>
            <button
                type="button"
                :class="secondaryButton"
                class="whitespace-normal!"
                :disabled="form.processing"
                @click="post(saveQuote.url(), 'Quotes/Show')"
            >
                Save as Draft Quote for Vendor Review
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-4">
            <p class="text-sm text-slate-600">
                Stock is held for {{ holdMinutes }} minutes while the vendor
                confirms.
            </p>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
                data-testid="checkout-submit-btn"
            >
                Place order
            </button>
        </div>
    </LinesEditor>
</template>
