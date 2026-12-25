<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const styles = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    error: 'border-rose-200 bg-rose-50 text-rose-900',
} as const;

const messages = computed(() =>
    (['success', 'warning', 'error'] as const).flatMap((type) => {
        const text = page.props.flash[type];

        return text ? [{ type, text }] : [];
    }),
);
</script>

<template>
    <div role="status" aria-live="polite">
        <p
            v-for="message in messages"
            :key="message.type"
            class="mb-4 rounded-md border px-4 py-3 text-sm"
            :class="styles[message.type]"
        >
            {{ message.text }}
        </p>
    </div>
</template>
