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
        const isListedBelow =
            type === 'error' && page.props.flash.shortages.length > 0;

        return text && !isListedBelow ? [{ type, text }] : [];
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
        <div
            v-if="page.props.flash.shortages.length > 0"
            class="mb-4 rounded-md border px-4 py-3 text-sm"
            :class="styles.error"
            data-testid="stock-shortage-alert"
        >
            <p class="font-semibold">Not enough stock</p>
            <ul class="mt-1">
                <li
                    v-for="shortage in page.props.flash.shortages"
                    :key="shortage.product_id"
                    class="tabular-nums"
                >
                    <span class="font-mono text-xs">{{ shortage.sku }}</span>:
                    {{ shortage.requested }} requested,
                    {{ shortage.available }} available
                </li>
            </ul>
        </div>
    </div>
</template>
