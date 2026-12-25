<script setup lang="ts">
import { formatMoney } from '@/composables/useMoney';
import type { CreditExposure } from '@/types/domain';

defineProps<{ credit: CreditExposure; currency: string }>();
</script>

<template>
    <div class="flex flex-col gap-2 text-sm">
        <p class="flex flex-wrap justify-between gap-x-4 tabular-nums">
            <span>
                <span class="font-semibold">{{
                    formatMoney(credit.exposure_cents, currency)
                }}</span>
                in open orders and unpaid invoices
            </span>
            <span class="text-slate-600">
                {{
                    credit.limit_cents === 0
                        ? 'Unlimited credit'
                        : `Limit ${formatMoney(credit.limit_cents, currency)}`
                }}
            </span>
        </p>
        <template v-if="credit.available_cents !== null">
            <progress
                class="h-2 w-full appearance-none overflow-hidden rounded-full bg-slate-200 [&::-webkit-progress-bar]:bg-slate-200"
                :class="
                    credit.available_cents === 0
                        ? '[&::-moz-progress-bar]:bg-rose-600 [&::-webkit-progress-value]:bg-rose-600'
                        : '[&::-moz-progress-bar]:bg-blue-600 [&::-webkit-progress-value]:bg-blue-600'
                "
                :value="credit.exposure_cents"
                :max="credit.limit_cents"
                aria-label="Credit used"
            />
            <p class="text-slate-600 tabular-nums">
                {{ formatMoney(credit.available_cents, currency) }} available
            </p>
        </template>
    </div>
</template>
