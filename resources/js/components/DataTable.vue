<script setup lang="ts">
defineProps<{ caption: string; isEmpty: boolean; emptyText: string }>();
</script>

<template>
    <div
        class="overflow-x-auto rounded-lg border border-slate-200 bg-white"
        tabindex="0"
        role="region"
        :aria-label="caption"
    >
        <table
            v-if="!isEmpty"
            class="w-full text-left text-sm [&_tbody_tr]:border-t [&_tbody_tr]:border-slate-200 [&_td]:px-3 [&_td]:py-3 [&_th]:px-3 [&_th]:py-3 [&_th]:font-medium [&_th]:whitespace-nowrap [&_thead]:text-slate-600"
        >
            <caption class="sr-only">
                {{ caption }}
            </caption>
            <slot />
        </table>
        <p v-else class="px-4 py-10 text-center text-sm text-slate-600">
            {{ emptyText }}
        </p>
    </div>
</template>
