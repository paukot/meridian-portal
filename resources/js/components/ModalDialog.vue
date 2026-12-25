<script setup lang="ts">
import { useId, useTemplateRef, watchEffect } from 'vue';

defineProps<{ title: string }>();

const isOpen = defineModel<boolean>('open', { required: true });

const titleId = useId();
const dialog = useTemplateRef<HTMLDialogElement>('dialog');

// showModal() traps focus, closes on Escape and restores focus to the button that opened it.
watchEffect(
    () => {
        if (isOpen.value) {
            dialog.value?.showModal();
        } else {
            dialog.value?.close();
        }
    },
    { flush: 'post' },
);
</script>

<template>
    <dialog
        ref="dialog"
        :aria-labelledby="titleId"
        class="m-auto w-full max-w-md rounded-lg p-6 text-slate-900 shadow-xl backdrop:bg-slate-900/50"
        @close="isOpen = false"
    >
        <template v-if="isOpen">
            <h2 :id="titleId" class="text-lg font-semibold">{{ title }}</h2>
            <slot />
        </template>
    </dialog>
</template>
