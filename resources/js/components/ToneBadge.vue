<script setup lang="ts">
export type Tone = 'neutral' | 'amber' | 'blue' | 'emerald' | 'rose';

defineProps<{ tone: Tone }>();

const tones: Record<Tone, string> = {
    neutral: 'bg-slate-100 text-slate-700',
    amber: 'bg-amber-100 text-amber-900',
    blue: 'bg-blue-100 text-blue-900',
    emerald: 'bg-emerald-100 text-emerald-900',
    rose: 'bg-rose-100 text-rose-900',
};
</script>

<template>
    <span
        class="inline-block rounded px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="tones[tone]"
    >
        <slot />
    </span>
</template>
