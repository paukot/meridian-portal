<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDateTime } from '@/composables/dates';
import { usePolling } from '@/composables/polling';
import { createQuote, errors, show } from '@/routes/bulk-imports';
import { show as showQuote } from '@/routes/quotes';
import type {
    BulkImportRowStatus,
    BulkImportStatus,
    Option,
} from '@/types/domain';
import type { Paginated } from '@/types/pagination';

const props = defineProps<{
    bulkImport: {
        id: number;
        original_filename: string;
        status: BulkImportStatus;
        total_rows: number;
        valid_rows: number;
        failed_rows: number;
        vendor: Option;
        uploaded_by: string;
        quote: { id: number; number: string } | null;
        created_at: string;
    };
    rows: Paginated<{
        id: number;
        row_number: number;
        raw_sku: string;
        raw_quantity: string;
        raw_notes: string | null;
        status: BulkImportRowStatus;
        error_message: string | null;
    }>;
    filters: { status: BulkImportRowStatus | null };
    maxQuoteLines: number;
}>();

const isConverting = ref(false);
const conversionErrors = ref<string[]>([]);

const isInProgress = computed(() =>
    ['pending', 'processing'].includes(props.bulkImport.status),
);
const isTooLargeForQuote = computed(
    () => props.bulkImport.valid_rows > props.maxQuoteLines,
);
const checkedRows = computed(
    () => props.bulkImport.valid_rows + props.bulkImport.failed_rows,
);
const tabs = computed(() => [
    { label: 'All', status: null, count: checkedRows.value },
    {
        label: 'Valid',
        status: 'valid' as const,
        count: props.bulkImport.valid_rows,
    },
    {
        label: 'Invalid',
        status: 'invalid' as const,
        count: props.bulkImport.failed_rows,
    },
]);

usePolling(['bulkImport', 'rows'], () => isInProgress.value);

function urlFor(status: BulkImportRowStatus | null): string {
    return show.url(props.bulkImport.id, {
        query: { status: status ?? undefined },
    });
}

function convert(): void {
    router.post(
        createQuote.url(props.bulkImport.id),
        {},
        {
            preserveScroll: true,
            onStart: () => (isConverting.value = true),
            onError: (messages) =>
                (conversionErrors.value = Object.values(messages)),
            onFinish: () => (isConverting.value = false),
        },
    );
}
</script>

<template>
    <PageHeader
        :title="bulkImport.original_filename"
        :description="`Order file for ${bulkImport.vendor.name}, uploaded by ${bulkImport.uploaded_by} on ${formatDateTime(bulkImport.created_at)} UTC`"
    >
        <div class="flex flex-wrap gap-2">
            <a
                v-if="!isInProgress && bulkImport.failed_rows > 0"
                :href="errors.url(bulkImport.id)"
                :class="secondaryButton"
                data-testid="bulk-import-errors-csv-btn"
                >Download failed rows CSV</a
            >
            <Link
                v-if="bulkImport.quote"
                :href="showQuote.url(bulkImport.quote.id)"
                :class="primaryButton"
                >Open quote {{ bulkImport.quote.number }}</Link
            >
            <button
                v-else-if="
                    !isInProgress &&
                    bulkImport.valid_rows > 0 &&
                    !isTooLargeForQuote
                "
                type="button"
                :class="primaryButton"
                :disabled="isConverting"
                data-testid="bulk-import-create-quote-btn"
                @click="convert"
            >
                Create draft quote from valid rows
            </button>
        </div>
    </PageHeader>

    <div
        v-if="conversionErrors.length > 0"
        role="alert"
        class="mb-4 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900"
    >
        <p v-for="message in conversionErrors" :key="message">{{ message }}</p>
    </div>

    <p
        v-if="!isInProgress && !bulkImport.quote && isTooLargeForQuote"
        class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
        data-testid="bulk-import-too-large"
    >
        This file cannot become a quote: it has
        {{ bulkImport.valid_rows.toLocaleString('en-US') }} valid rows, and a
        quote can have at most {{ maxQuoteLines.toLocaleString('en-US') }}
        lines. Split the file and upload the parts separately.
    </p>

    <section
        class="mb-6 flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-5 text-sm"
    >
        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 tabular-nums">
            <StatusBadge
                :status="bulkImport.status"
                data-testid="bulk-import-status"
            />
            <span>{{ bulkImport.total_rows }} rows</span>
            <span>
                <span data-testid="bulk-import-valid-count">{{
                    bulkImport.valid_rows
                }}</span>
                valid
            </span>
            <span>
                <span data-testid="bulk-import-failed-count">{{
                    bulkImport.failed_rows
                }}</span>
                failed
            </span>
        </div>
        <progress
            v-if="isInProgress"
            class="h-2 w-full appearance-none overflow-hidden rounded-full bg-slate-200 [&::-moz-progress-bar]:bg-blue-600 [&::-webkit-progress-bar]:bg-slate-200 [&::-webkit-progress-value]:bg-blue-600"
            :value="checkedRows"
            :max="bulkImport.total_rows"
            aria-label="Rows checked"
        />
    </section>

    <nav
        aria-label="Row status"
        class="mb-4 flex flex-wrap gap-1 border-b border-slate-200"
    >
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="urlFor(tab.status)"
            preserve-scroll
            :aria-current="filters.status === tab.status ? 'page' : undefined"
            class="-mb-px border-b-2 px-3 py-2 text-sm font-medium tabular-nums"
            :class="
                filters.status === tab.status
                    ? 'border-blue-600 text-blue-700'
                    : 'border-transparent text-slate-600 hover:border-slate-400'
            "
            >{{ tab.label }} ({{ tab.count }})</Link
        >
    </nav>

    <DataTable
        caption="Rows"
        :is-empty="rows.data.length === 0"
        :empty-text="
            isInProgress ? 'Checking the file…' : 'No rows with this status.'
        "
    >
        <thead>
            <tr>
                <th scope="col" class="text-right">Row</th>
                <th scope="col">SKU</th>
                <th scope="col" class="text-right">Quantity</th>
                <th scope="col">Notes</th>
                <th scope="col">Result</th>
            </tr>
        </thead>
        <tbody class="align-top">
            <tr
                v-for="row in rows.data"
                :key="row.id"
                :data-testid="`bulk-import-row-${row.row_number}`"
            >
                <td class="text-right tabular-nums">{{ row.row_number }}</td>
                <td class="max-w-64 font-mono text-xs break-words">
                    {{ row.raw_sku }}
                </td>
                <td class="text-right break-all tabular-nums">
                    {{ row.raw_quantity }}
                </td>
                <td class="max-w-64 break-words">{{ row.raw_notes }}</td>
                <td>
                    <StatusBadge :status="row.status" />
                    <p v-if="row.error_message" class="mt-1 text-rose-700">
                        {{ row.error_message }}
                    </p>
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="rows" />
</template>
