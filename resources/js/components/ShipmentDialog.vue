<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import {
    inputClass,
    primaryButton,
    secondaryButton,
} from '@/components/controls';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { ship } from '@/routes/orders';

export interface OpenItem {
    id: number;
    sku_snapshot: string;
    name_snapshot: string;
    remaining: number;
}

const props = defineProps<{ orderId: number; items: OpenItem[] }>();
const isOpen = defineModel<boolean>('open', { required: true });

const form = useForm<{
    quantities: Record<number, number | ''>;
    carrier: string;
    tracking_number: string;
    notes: string;
}>({ quantities: {}, carrier: '', tracking_number: '', notes: '' });

// Start each shipment with everything that is still open.
watch(isOpen, (opened) => {
    if (opened) {
        form.reset();
        form.clearErrors();
        form.quantities = Object.fromEntries(
            props.items.map((item) => [item.id, item.remaining]),
        );
    }
});

const itemsError = computed(
    () =>
        Object.entries(form.errors).find(([field]) =>
            field.startsWith('items'),
        )?.[1],
);

function submit(): void {
    form.transform(({ quantities, ...details }) => ({
        ...details,
        items: Object.entries(quantities)
            .filter(([, quantity]) => Number(quantity) > 0)
            .map(([id, quantity]) => ({
                order_item_id: Number(id),
                quantity: Number(quantity),
            })),
    })).post(ship.url(props.orderId), {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
}
</script>

<template>
    <ModalDialog v-model:open="isOpen" title="Create shipment">
        <form class="mt-4 flex flex-col gap-4" @submit.prevent="submit">
            <fieldset class="flex flex-col gap-3">
                <legend class="mb-2 text-sm text-slate-600">
                    Enter 0 for products that ship later.
                </legend>
                <label
                    v-for="item in items"
                    :key="item.id"
                    class="flex items-center justify-between gap-4 text-sm"
                >
                    <span class="min-w-0">
                        <span class="block font-medium">{{
                            item.name_snapshot
                        }}</span>
                        <span class="font-mono text-xs">{{
                            item.sku_snapshot
                        }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-2 tabular-nums">
                        <input
                            v-model.number="form.quantities[item.id]"
                            type="number"
                            min="0"
                            :max="item.remaining"
                            step="1"
                            :class="inputClass"
                            class="w-24!"
                            :data-testid="`shipment-quantity-${item.sku_snapshot}`"
                        />
                        of {{ item.remaining }}
                    </span>
                </label>
                <p v-if="itemsError" role="alert" class="text-sm text-rose-700">
                    {{ itemsError }}
                </p>
            </fieldset>
            <FormField
                v-slot="{ field }"
                label="Carrier"
                :error="form.errors.carrier"
            >
                <input v-bind="field" v-model="form.carrier" maxlength="100" />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Tracking number"
                :error="form.errors.tracking_number"
            >
                <input
                    v-bind="field"
                    v-model="form.tracking_number"
                    maxlength="128"
                />
            </FormField>
            <FormField
                v-slot="{ field }"
                label="Notes"
                :error="form.errors.notes"
            >
                <textarea
                    v-bind="field"
                    v-model="form.notes"
                    rows="2"
                    maxlength="2000"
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
                    Record shipment
                </button>
            </div>
        </form>
    </ModalDialog>
</template>
