<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { formatDateTime } from '@/composables/dates';
import { show, store } from '@/routes/bulk-imports';
import { show as showQuote } from '@/routes/quotes';
import type { BulkImportStatus, Option } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

const props = defineProps<{
    vendors: Option[];
    maxRows: number;
    imports: Paginated<{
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
    }>;
}>();

const template = `data:text/csv;charset=utf-8,${encodeURIComponent(
    'sku,quantity,notes\r\nEXAMPLE-SKU,10,Optional note\r\n',
)}`;

const isDragging = ref(false);
const form = useForm<{ vendor_id: number | ''; file: File | null }>({
    vendor_id: props.vendors.length === 1 ? (props.vendors[0]?.id ?? '') : '',
    file: null,
});

function choose(files: FileList | null | undefined): void {
    form.file = files?.[0] ?? null;
    form.clearErrors('file');
}

function drop(event: DragEvent): void {
    isDragging.value = false;
    choose(event.dataTransfer?.files);
}
</script>

<template>
    <PageHeader
        title="Bulk CSV imports"
        description="Upload an order file, fix what does not match, and turn the rest into a draft quote."
    />

    <form
        class="mb-8 flex max-w-2xl flex-col gap-5 rounded-lg border border-slate-200 bg-white p-5"
        @submit.prevent="form.post(store.url())"
    >
        <FormField
            v-slot="{ field }"
            label="Vendor"
            :error="form.errors.vendor_id"
        >
            <select v-bind="field" v-model="form.vendor_id" required>
                <option value="" disabled>Choose a vendor</option>
                <option
                    v-for="vendor in vendors"
                    :key="vendor.id"
                    :value="vendor.id"
                >
                    {{ vendor.name }}
                </option>
            </select>
        </FormField>

        <div class="flex flex-col gap-1.5">
            <label
                class="flex cursor-pointer flex-col items-center gap-1 rounded-md border-2 border-dashed px-4 py-8 text-center text-sm focus-within:border-blue-600"
                :class="
                    isDragging
                        ? 'border-blue-600 bg-blue-50'
                        : 'border-slate-300 hover:border-slate-500'
                "
                @dragover.prevent="isDragging = true"
                @dragleave="isDragging = false"
                @drop.prevent="drop"
            >
                <span class="font-medium break-all">{{
                    form.file?.name ?? 'Drop a CSV file here or choose one'
                }}</span>
                <span class="text-slate-600">
                    Up to 5 MB and {{ maxRows.toLocaleString('en-US') }} rows
                </span>
                <input
                    type="file"
                    accept=".csv,text/csv"
                    class="sr-only"
                    aria-describedby="import-file-hint import-file-error"
                    data-testid="bulk-import-file"
                    @change="choose(($event.target as HTMLInputElement).files)"
                />
            </label>
            <p id="import-file-hint" class="text-sm text-slate-600">
                Needs the columns <code>sku</code> and <code>quantity</code>;
                <code>notes</code> is optional. Commas and semicolons both work.
                <a
                    :href="template"
                    download="order-template.csv"
                    :class="textLink"
                    >Download a template</a
                >
            </p>
            <p
                id="import-file-error"
                role="alert"
                class="text-sm text-rose-700 empty:hidden"
            >
                {{ form.errors.file }}
            </p>
        </div>

        <button
            type="submit"
            :class="primaryButton"
            class="self-start"
            :disabled="form.processing || !form.file"
            data-testid="bulk-import-submit"
        >
            {{ form.processing ? 'Uploading…' : 'Upload' }}
        </button>
    </form>

    <h2 class="mb-3 font-semibold">Past imports</h2>
    <DataTable
        caption="Past imports"
        :is-empty="imports.data.length === 0"
        empty-text="Your company has not imported a file yet."
    >
        <thead>
            <tr>
                <th scope="col">File</th>
                <th scope="col">Vendor</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Rows</th>
                <th scope="col" class="text-right">Failed</th>
                <th scope="col">Quote</th>
                <th scope="col">Uploaded (UTC)</th>
            </tr>
        </thead>
        <tbody class="align-top">
            <tr v-for="item in imports.data" :key="item.id">
                <td class="max-w-64 break-words">
                    <Link :href="show.url(item.id)" :class="textLink">{{
                        item.original_filename
                    }}</Link>
                </td>
                <td>{{ item.vendor.name }}</td>
                <td><StatusBadge :status="item.status" /></td>
                <td class="text-right tabular-nums">{{ item.total_rows }}</td>
                <td class="text-right tabular-nums">{{ item.failed_rows }}</td>
                <td class="whitespace-nowrap">
                    <Link
                        v-if="item.quote"
                        :href="showQuote.url(item.quote.id)"
                        :class="textLink"
                        >{{ item.quote.number }}</Link
                    >
                </td>
                <td class="tabular-nums">
                    <p class="whitespace-nowrap">
                        {{ formatDateTime(item.created_at) }}
                    </p>
                    <p class="text-slate-600">{{ item.uploaded_by }}</p>
                </td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="imports" />
</template>
