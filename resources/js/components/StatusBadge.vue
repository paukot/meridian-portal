<script setup lang="ts">
import type { Tone } from '@/components/ToneBadge.vue';
import ToneBadge from '@/components/ToneBadge.vue';
import type { QuoteStatus } from '@/types/domain';

defineProps<{ status: QuoteStatus }>();

const badges: Record<QuoteStatus, { label: string; tone: Tone }> = {
    draft: { label: 'Draft', tone: 'amber' },
    submitted: { label: 'Submitted', tone: 'amber' },
    approved: { label: 'Approved', tone: 'blue' },
    rejected: { label: 'Rejected', tone: 'rose' },
    converted: { label: 'Converted', tone: 'emerald' },
    expired: { label: 'Expired', tone: 'neutral' },
};
</script>

<template>
    <ToneBadge :tone="badges[status].tone">
        {{ badges[status].label }}
    </ToneBadge>
</template>
