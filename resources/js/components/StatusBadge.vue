<script setup lang="ts">
import type { Tone } from '@/components/ToneBadge.vue';
import ToneBadge from '@/components/ToneBadge.vue';
import type {
    BulkImportRowStatus,
    BulkImportStatus,
    InvoiceStatus,
    OrderStatus,
    QuoteStatus,
    ReservationStatus,
} from '@/types/domain';

type Status =
    | QuoteStatus
    | OrderStatus
    | InvoiceStatus
    | ReservationStatus
    | BulkImportStatus
    | BulkImportRowStatus;

defineProps<{ status: Status }>();

const badges: Record<Status, { label: string; tone: Tone }> = {
    draft: { label: 'Draft', tone: 'amber' },
    submitted: { label: 'Submitted', tone: 'amber' },
    approved: { label: 'Approved', tone: 'blue' },
    rejected: { label: 'Rejected', tone: 'rose' },
    converted: { label: 'Converted', tone: 'emerald' },
    expired: { label: 'Expired', tone: 'neutral' },
    pending_confirmation: { label: 'Pending Confirmation', tone: 'amber' },
    confirmed: { label: 'Confirmed', tone: 'blue' },
    partially_fulfilled: { label: 'Partially Fulfilled', tone: 'blue' },
    fulfilled: { label: 'Fulfilled', tone: 'emerald' },
    cancelled: { label: 'Cancelled', tone: 'rose' },
    generating: { label: 'Generating', tone: 'amber' },
    issued: { label: 'Issued', tone: 'blue' },
    paid: { label: 'Paid', tone: 'emerald' },
    overdue: { label: 'Overdue', tone: 'rose' },
    void: { label: 'Void', tone: 'neutral' },
    active: { label: 'Active', tone: 'amber' },
    committed: { label: 'Committed', tone: 'blue' },
    consumed: { label: 'Consumed', tone: 'emerald' },
    released: { label: 'Released', tone: 'neutral' },
    pending: { label: 'Pending', tone: 'amber' },
    processing: { label: 'Processing', tone: 'amber' },
    completed: { label: 'Completed', tone: 'emerald' },
    completed_with_warnings: {
        label: 'Completed with warnings',
        tone: 'blue',
    },
    failed: { label: 'Failed', tone: 'rose' },
    valid: { label: 'Valid', tone: 'emerald' },
    invalid: { label: 'Invalid', tone: 'rose' },
};
</script>

<template>
    <ToneBadge :tone="badges[status].tone">
        {{ badges[status].label }}
    </ToneBadge>
</template>
