<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { formatDateTime, formatRemaining } from '@/composables/dates';

const props = defineProps<{ expiresAt: string }>();

const now = ref(Date.now());
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 1000);
});
onUnmounted(() => clearInterval(timer));

const remaining = computed(() => Date.parse(props.expiresAt) - now.value);
</script>

<template>
    <time
        :datetime="expiresAt"
        :title="`${formatDateTime(expiresAt)} UTC`"
        class="tabular-nums"
    >
        {{ remaining > 0 ? `in ${formatRemaining(remaining)}` : 'now' }}
    </time>
</template>
