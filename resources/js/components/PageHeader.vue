<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    title: string;
    description?: string;
    titleTestId?: string;
}>();
</script>

<template>
    <Head :title="title" />

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1
                class="text-2xl font-semibold tracking-tight"
                :data-testid="titleTestId"
            >
                {{ title }}
            </h1>
            <p v-if="description" class="mt-1 text-sm text-slate-600">
                {{ description }}
            </p>
        </div>
        <slot />
    </div>
</template>
