<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { primaryButton, secondaryButton } from '@/components/controls';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { stock } from '@/routes/vendor/products';

const props = defineProps<{
    product: {
        id: number;
        sku: string;
        stock_on_hand: number;
        held_quantity: number;
    };
}>();

const isOpen = defineModel<boolean>('open', { required: true });

const form = useForm({
    stock_on_hand: props.product.stock_on_hand,
    reason: '',
});

function submit(): void {
    form.post(stock.url(props.product.id), {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
}
</script>

<template>
    <ModalDialog
        v-model:open="isOpen"
        :title="`Adjust stock of ${product.sku}`"
    >
        <dl class="mt-4 grid grid-cols-2 gap-4 text-sm">
            <div>
                <dt class="text-slate-600">On hand</dt>
                <dd class="font-semibold tabular-nums">
                    {{ product.stock_on_hand }}
                </dd>
            </div>
            <div>
                <dt class="text-slate-600">Held by open orders</dt>
                <dd class="font-semibold tabular-nums">
                    {{ product.held_quantity }}
                </dd>
            </div>
        </dl>
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="submit">
            <FormField
                v-slot="{ field }"
                label="New stock on hand"
                :error="form.errors.stock_on_hand"
            >
                <input
                    v-bind="field"
                    v-model.number="form.stock_on_hand"
                    type="number"
                    min="0"
                    step="1"
                    required
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Reason"
                hint="Recorded in the audit log."
                :error="form.errors.reason"
            >
                <input
                    v-bind="field"
                    v-model="form.reason"
                    required
                    maxlength="255"
                />
            </FormField>
            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    @click="isOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    :class="primaryButton"
                    :disabled="form.processing"
                >
                    Save stock
                </button>
            </div>
        </form>
    </ModalDialog>
</template>
