<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { textLink } from '@/components/controls';
import { formatDateTime } from '@/composables/dates';
import { read } from '@/routes/notifications';
import type { PortalNotification } from '@/types/domain';

defineProps<{ entries: PortalNotification[] }>();

function markRead(id: string): void {
    router.post(
        read.url(id),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: ['notifications', 'latestNotifications', 'entries'],
        },
    );
}
</script>

<template>
    <ul class="divide-y divide-slate-200">
        <li
            v-for="entry in entries"
            :key="entry.id"
            class="p-4 text-sm"
            :class="{ 'bg-blue-50': !entry.read_at }"
            data-testid="notification-entry"
        >
            <p class="font-medium">
                <span v-if="!entry.read_at" class="sr-only">Unread: </span>
                <Link :href="entry.action_url" :class="textLink">{{
                    entry.title
                }}</Link>
            </p>
            <p class="mt-1 break-words">{{ entry.body }}</p>
            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
                <time
                    :datetime="entry.created_at"
                    class="text-slate-600 tabular-nums"
                    >{{ formatDateTime(entry.created_at) }} UTC</time
                >
                <a
                    v-if="entry.download_url"
                    :href="entry.download_url"
                    :class="textLink"
                    >Download PDF</a
                >
                <button
                    v-if="!entry.read_at"
                    type="button"
                    :class="textLink"
                    class="cursor-pointer"
                    :aria-label="`Mark “${entry.title}” as read`"
                    @click="markRead(entry.id)"
                >
                    Mark read
                </button>
            </div>
        </li>
    </ul>
</template>
