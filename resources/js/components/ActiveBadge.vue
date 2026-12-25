<script setup lang="ts">
import ToneBadge from '@/components/ToneBadge.vue';

defineProps<{ isActive: boolean }>();
</script>

<template>
    <ToneBadge :tone="isActive ? 'emerald' : 'neutral'">
        {{ isActive ? 'Active' : 'Inactive' }}
    </ToneBadge>
</template>
