<script setup lang="ts">
import { formatDateTime } from '@/composables/dates';
import type { TimelineEntry } from '@/types/domain';

defineProps<{ entries: TimelineEntry[] }>();

const labels: Partial<Record<string, string>> = {
    'quote.created': 'Draft created',
    'quote.updated': 'Draft changed',
    'quote.submitted': 'Submitted for review',
    'quote.auto_approved': 'Approved automatically',
    'quote.approved': 'Approved',
    'quote.rejected': 'Rejected',
    'quote.expired': 'Expired',
    'quote.converted': 'Turned into an order',
    'order.created': 'Order placed',
    'order.confirmed': 'Confirmed',
    'order.status_changed': 'Shipped',
    'order.cancelled': 'Cancelled',
    'invoice.created': 'Created',
    'invoice.issued': 'Issued',
    'invoice.marked_paid': 'Marked as paid',
    'invoice.marked_overdue': 'Overdue',
    'invoice.voided': 'Voided',
    'order.reservation_expired': 'Expired, not confirmed in time',
};
</script>

<template>
    <section aria-labelledby="audit-timeline-title">
        <h2 id="audit-timeline-title" class="font-semibold">History</h2>
        <p class="text-sm text-slate-600">Times are in UTC.</p>
        <ol
            data-testid="audit-timeline"
            class="mt-4 flex flex-col gap-4 border-l border-slate-300 pl-4"
        >
            <li
                v-for="entry in entries"
                :key="entry.id"
                data-testid="audit-entry"
                class="text-sm"
            >
                <p class="font-medium">
                    {{ labels[entry.event] ?? entry.event }}
                </p>
                <p class="text-slate-600">
                    {{ entry.actor ?? 'System' }},
                    <time :datetime="entry.created_at" class="tabular-nums">{{
                        formatDateTime(entry.created_at)
                    }}</time>
                </p>
            </li>
        </ol>
    </section>
</template>
