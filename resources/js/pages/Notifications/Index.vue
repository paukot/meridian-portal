<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { secondaryButton } from '@/components/controls';
import NotificationList from '@/components/NotificationList.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { readAll } from '@/routes/notifications';
import type { PortalNotification } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

defineProps<{ entries: Paginated<PortalNotification> }>();

const page = usePage();

function markAllRead(): void {
    router.post(readAll.url(), {}, { preserveScroll: true });
}
</script>

<template>
    <PageHeader title="Notifications">
        <button
            v-if="page.props.notifications.unreadCount > 0"
            type="button"
            :class="secondaryButton"
            data-testid="notification-read-all-btn"
            @click="markAllRead"
        >
            Mark all read
        </button>
    </PageHeader>

    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <p
            v-if="entries.data.length === 0"
            class="px-4 py-10 text-center text-sm text-slate-600"
        >
            You have no notifications.
        </p>
        <NotificationList v-else :entries="entries.data" />
    </div>
    <PaginationLinks :page="entries" />
</template>
