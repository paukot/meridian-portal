<script setup lang="ts">
import FormField from '@/components/FormField.vue';
import type { BillingAddress } from '@/types/domain';

defineProps<{ errors: Partial<Record<string, string>> }>();

const address = defineModel<BillingAddress>({ required: true });
</script>

<template>
    <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="mb-4 font-semibold">Billing address</legend>
        <FormField
            v-slot="{ field }"
            label="Street"
            :error="errors['billing_address.street']"
            class="sm:col-span-2"
        >
            <input
                v-bind="field"
                v-model="address.street"
                required
                maxlength="200"
            />
        </FormField>
        <FormField
            v-slot="{ field }"
            label="City"
            :error="errors['billing_address.city']"
        >
            <input
                v-bind="field"
                v-model="address.city"
                required
                maxlength="120"
            />
        </FormField>
        <FormField
            v-slot="{ field }"
            label="Postal code"
            :error="errors['billing_address.postal_code']"
        >
            <input
                v-bind="field"
                v-model="address.postal_code"
                required
                maxlength="20"
            />
        </FormField>
        <FormField
            v-slot="{ field }"
            label="Country code"
            hint="Two letters, such as US."
            :error="errors['billing_address.country']"
        >
            <input
                v-bind="field"
                v-model="address.country"
                required
                maxlength="2"
                pattern="[A-Z]{2}"
                title="Two capital letters"
            />
        </FormField>
    </fieldset>
</template>
