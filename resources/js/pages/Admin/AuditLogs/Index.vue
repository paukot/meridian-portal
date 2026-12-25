<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import AuditDiff from '@/components/AuditDiff.vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { auditLogs } from '@/routes/admin';
import type { Option } from '@/types/domain';
import type { Paginated } from '@/types/pagination';

type Actor = Option & { email: string };
type Values = Record<string, unknown> | null;

const props = defineProps<{
    logs: Paginated<{
        id: number;
        event: string;
        auditable_type: string;
        auditable_id: number;
        old_values: Values;
        new_values: Values;
        metadata: Values;
        actor: Actor | null;
        created_at: string;
    }>;
    filters: {
        event: string | null;
        auditable_type: string | null;
        actor_id: number | null;
        from: string | null;
        to: string | null;
    };
    events: string[];
    types: string[];
    actors: Actor[];
}>();

const filters = reactive({ ...props.filters });
const expandedIds = ref(new Set<number>());

const timestamp = new Intl.DateTimeFormat('en-GB', {
    dateStyle: 'medium',
    timeStyle: 'medium',
    timeZone: 'UTC',
});

function applyFilters(): void {
    router.get(
        auditLogs.url(),
        Object.fromEntries(
            Object.entries(filters).filter(([, value]) => value),
        ) as Record<string, string | number>,
        { preserveState: true, replace: true },
    );
}

function toggle(id: number): void {
    if (!expandedIds.value.delete(id)) {
        expandedIds.value.add(id);
    }
}
</script>

<template>
    <PageHeader title="Audit log" description="Times are in UTC." />

    <form
        role="search"
        class="mb-6 grid items-end gap-3 sm:grid-cols-3 xl:grid-cols-6"
        @submit.prevent="applyFilters"
    >
        <FormField v-slot="{ field }" label="Event">
            <select v-bind="field" v-model="filters.event">
                <option :value="null">All events</option>
                <option v-for="event in events" :key="event">
                    {{ event }}
                </option>
            </select>
        </FormField>
        <FormField v-slot="{ field }" label="Record type">
            <select v-bind="field" v-model="filters.auditable_type">
                <option :value="null">All types</option>
                <option v-for="type in types" :key="type">{{ type }}</option>
            </select>
        </FormField>
        <FormField v-slot="{ field }" label="User">
            <select v-bind="field" v-model="filters.actor_id">
                <option :value="null">All users</option>
                <option
                    v-for="actor in actors"
                    :key="actor.id"
                    :value="actor.id"
                >
                    {{ actor.name }} ({{ actor.email }})
                </option>
            </select>
        </FormField>
        <FormField v-slot="{ field }" label="From">
            <input v-bind="field" v-model="filters.from" type="date" />
        </FormField>
        <FormField v-slot="{ field }" label="To">
            <input v-bind="field" v-model="filters.to" type="date" />
        </FormField>
        <div class="flex gap-2">
            <button type="submit" :class="primaryButton">Filter</button>
            <Link
                :href="auditLogs.url()"
                :preserve-state="false"
                :class="secondaryButton"
                >Reset</Link
            >
        </div>
    </form>

    <DataTable
        caption="Audit log"
        :is-empty="logs.data.length === 0"
        empty-text="No entries match these filters."
    >
        <thead>
            <tr>
                <th scope="col">Time</th>
                <th scope="col">Event</th>
                <th scope="col">Record</th>
                <th scope="col">User</th>
                <th scope="col"><span class="sr-only">Changes</span></th>
            </tr>
        </thead>
        <tbody>
            <template v-for="log in logs.data" :key="log.id">
                <tr data-testid="audit-entry">
                    <td class="whitespace-nowrap tabular-nums">
                        {{ timestamp.format(new Date(log.created_at)) }}
                    </td>
                    <td class="font-mono">{{ log.event }}</td>
                    <td class="whitespace-nowrap">
                        {{ log.auditable_type }} #{{ log.auditable_id }}
                    </td>
                    <td>{{ log.actor?.name ?? 'System' }}</td>
                    <td class="text-right">
                        <button
                            type="button"
                            :class="secondaryButton"
                            :aria-expanded="expandedIds.has(log.id)"
                            :aria-label="`Changes in entry ${log.id}`"
                            @click="toggle(log.id)"
                        >
                            {{ expandedIds.has(log.id) ? 'Hide' : 'Changes' }}
                        </button>
                    </td>
                </tr>
                <tr v-if="expandedIds.has(log.id)">
                    <td colspan="5" class="bg-slate-50">
                        <AuditDiff
                            :old-values="log.old_values"
                            :new-values="log.new_values"
                            :metadata="log.metadata"
                        />
                    </td>
                </tr>
            </template>
        </tbody>
    </DataTable>
    <PaginationLinks :page="logs" />
</template>
