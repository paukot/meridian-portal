<script setup lang="ts">
import { computed, useId } from 'vue';
import { inputClass } from '@/components/controls';

const props = defineProps<{ label: string; error?: string; hint?: string }>();

const id = useId();

/** Bind these to the control so its label, hint and error are announced with it. */
const field = computed(() => ({
    id,
    class: inputClass,
    'aria-invalid': Boolean(props.error),
    'aria-describedby': `${id}-hint ${id}-error`,
}));
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <slot :field="field" />
        <p :id="`${id}-hint`" class="text-sm text-slate-600 empty:hidden">
            {{ hint }}
        </p>
        <p
            :id="`${id}-error`"
            role="alert"
            class="text-sm text-rose-700 empty:hidden"
        >
            {{ error }}
        </p>
    </div>
</template>
