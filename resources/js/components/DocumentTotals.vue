<script setup lang="ts">
import { useMoney } from '@/composables/useMoney';

defineProps<{
    document: {
        currency: string;
        tax_rate_bps: number;
        subtotal_cents: number;
        tax_cents: number;
        total_cents: number;
    };
    totalTestId: string;
}>();

const { formatMoney, formatBps } = useMoney();
</script>

<template>
    <dl
        class="ml-auto grid w-full max-w-xs grid-cols-[1fr_auto] gap-x-6 gap-y-2 px-3 text-sm tabular-nums [&_dd]:text-right"
    >
        <dt class="text-slate-600">Subtotal</dt>
        <dd>{{ formatMoney(document.subtotal_cents, document.currency) }}</dd>
        <dt class="text-slate-600">
            VAT ({{ formatBps(document.tax_rate_bps) }})
        </dt>
        <dd>{{ formatMoney(document.tax_cents, document.currency) }}</dd>
        <dt class="text-base font-semibold">Total</dt>
        <dd class="text-base font-semibold" :data-testid="totalTestId">
            {{ formatMoney(document.total_cents, document.currency) }}
        </dd>
    </dl>
</template>
