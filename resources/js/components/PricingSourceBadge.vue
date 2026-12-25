<script setup lang="ts">
import type { Tone } from '@/components/ToneBadge.vue';
import ToneBadge from '@/components/ToneBadge.vue';
import type { PricingSource } from '@/types/domain';

defineProps<{ source: PricingSource }>();

const badges: Record<PricingSource, { label: string; tone: Tone }> = {
    price_list: { label: 'Contract Price', tone: 'blue' },
    volume_tier: { label: 'Volume Tier', tone: 'emerald' },
    base: { label: 'Base Price', tone: 'neutral' },
};
</script>

<template>
    <ToneBadge :tone="badges[source].tone">
        {{ badges[source].label }}
    </ToneBadge>
</template>
