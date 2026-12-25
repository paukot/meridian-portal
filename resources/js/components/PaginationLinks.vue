<script setup lang="ts" generic="T">
import { Link } from '@inertiajs/vue3';
import { secondaryButton } from '@/components/controls';
import type { Paginated } from '@/types/pagination';

defineProps<{ page: Paginated<T> }>();
</script>

<template>
    <nav
        v-if="page.total > 0"
        aria-label="Pagination"
        class="mt-4 flex items-center justify-between gap-4 text-sm"
    >
        <p class="text-slate-600 tabular-nums">
            {{ page.from }}–{{ page.to }} of {{ page.total }}
        </p>
        <div v-if="page.prev_page_url || page.next_page_url" class="flex gap-2">
            <Link
                v-if="page.prev_page_url"
                :href="page.prev_page_url"
                :class="secondaryButton"
            >
                Previous
            </Link>
            <Link
                v-if="page.next_page_url"
                :href="page.next_page_url"
                :class="secondaryButton"
            >
                Next
            </Link>
        </div>
    </nav>
</template>
