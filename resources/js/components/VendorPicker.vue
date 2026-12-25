<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import type { Option } from '@/types/domain';

const props = defineProps<{
    vendors: Option[];
    vendorId: number | undefined;
    /** What is being made, e.g. "quote". */
    document: string;
    urlFor: (vendorId: string) => string;
}>();

function choose(event: Event): void {
    const vendorId = (event.target as HTMLSelectElement).value;

    router.get(props.urlFor(vendorId), {}, { replace: true });
}
</script>

<template>
    <FormField
        v-slot="{ field }"
        label="Vendor"
        :hint="
            vendorId
                ? 'Choosing another vendor clears the products below.'
                : `Each ${document} has products of one vendor.`
        "
        class="mb-6 max-w-sm"
    >
        <select v-bind="field" :value="vendorId ?? ''" @change="choose">
            <option value="" disabled>Choose a vendor</option>
            <option
                v-for="option in vendors"
                :key="option.id"
                :value="option.id"
            >
                {{ option.name }}
            </option>
        </select>
    </FormField>
</template>
