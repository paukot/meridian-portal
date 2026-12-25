<script setup lang="ts">
import { ref, useTemplateRef, watch } from 'vue';
import { parseMajorToCents } from '@/composables/useMoney';

/**
 * Edits an integer number of hundredths (cents or basis points) as a decimal such as `19.99`.
 * Holds null while the text is not a valid amount, and then blocks the form from submitting.
 */
const model = defineModel<number | null>({ required: true });

const input = useTemplateRef<HTMLInputElement>('input');
const text = ref(toText(model.value));

function toText(hundredths: number | null): string {
    return hundredths === null ? '' : (hundredths / 100).toFixed(2);
}

function parse(value: string): number | null {
    try {
        return parseMajorToCents(value);
    } catch {
        return null;
    }
}

function update(event: Event): void {
    text.value = (event.target as HTMLInputElement).value;

    // Keep the result: `model.value` still reads as the old value until the parent re-renders.
    const hundredths = parse(text.value);

    model.value = hundredths;
    input.value?.setCustomValidity(
        text.value !== '' && hundredths === null
            ? 'Enter a number with up to two decimals, such as 19.99.'
            : '',
    );
}

watch(model, (value) => {
    if (value !== parse(text.value)) {
        text.value = toText(value);
        input.value?.setCustomValidity('');
    }
});
</script>

<template>
    <input
        ref="input"
        type="text"
        inputmode="decimal"
        autocomplete="off"
        :value="text"
        @input="update"
    />
</template>
