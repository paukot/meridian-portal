<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { primaryButton, secondaryButton } from '@/components/controls';
import LinesEditor from '@/components/LinesEditor.vue';
import { useLinesForm } from '@/composables/linesForm';
import { index, show, store, update } from '@/routes/quotes';
import type { OrderableProduct, VendorTerms } from '@/types/domain';

const props = defineProps<{
    /** Null while creating. */
    quoteId: number | null;
    vendor: VendorTerms;
    products: OrderableProduct[];
    notes: string;
    /** Names are needed for products that are no longer for sale. */
    items: { product_id: number; quantity: number; label?: string }[];
    /** A callback, not an event: this form is already unmounted when it runs. */
    afterCreate?: () => void;
}>();

const form = useLinesForm(props.vendor.id, props.items, props.notes);
const labels = new Map(
    props.items.map((item) => [item.product_id, item.label ?? '']),
);

function submit(): void {
    if (props.quoteId !== null) {
        form.put(update.url(props.quoteId));

        return;
    }

    form.post(store.url(), {
        // A refused quote also counts as a success here: it returns to this page with a message.
        onSuccess: (page) => {
            if (page.component === 'Quotes/Show') {
                props.afterCreate?.();
            }
        },
    });
}
</script>

<template>
    <LinesEditor
        :form="form"
        :vendor="vendor"
        :products="products"
        :labels="labels"
        @submit="submit"
    >
        <div class="flex flex-wrap justify-end gap-2">
            <Link
                :href="quoteId === null ? index.url() : show.url(quoteId)"
                :class="secondaryButton"
                >Cancel</Link
            >
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ quoteId === null ? 'Save draft' : 'Save changes' }}
            </button>
        </div>
    </LinesEditor>
</template>
