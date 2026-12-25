<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
</script>

<template>
    <main
        class="mx-auto flex min-h-screen w-full max-w-md flex-col justify-center px-4 py-12"
    >
        <p class="mb-8 text-lg font-semibold tracking-tight">Meridian B2B</p>
        <FlashMessages />
        <slot />
    </main>
</template>
