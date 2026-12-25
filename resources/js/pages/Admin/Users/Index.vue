<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ActiveBadge from '@/components/ActiveBadge.vue';
import { primaryButton, textLink } from '@/components/controls';
import DataTable from '@/components/DataTable.vue';
import PageHeader from '@/components/PageHeader.vue';
import PaginationLinks from '@/components/PaginationLinks.vue';
import { roleLabels } from '@/composables/roles';
import { create, edit } from '@/routes/admin/users';
import type { UserRole } from '@/types/inertia';
import type { Paginated } from '@/types/pagination';

defineProps<{
    users: Paginated<{
        id: number;
        name: string;
        email: string;
        role: UserRole;
        organisation: string | null;
        is_active: boolean;
        can_update: boolean;
    }>;
}>();
</script>

<template>
    <PageHeader title="Users">
        <Link :href="create.url()" :class="primaryButton">New user</Link>
    </PageHeader>

    <DataTable
        caption="Users"
        :is-empty="users.data.length === 0"
        empty-text="No users yet."
    >
        <thead>
            <tr>
                <th scope="col">Name</th>
                <th scope="col">Email</th>
                <th scope="col">Role</th>
                <th scope="col">Organisation</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="row in users.data" :key="row.id">
                <td>
                    <Link
                        v-if="row.can_update"
                        :href="edit.url(row.id)"
                        :class="textLink"
                    >
                        {{ row.name }}
                    </Link>
                    <template v-else>
                        {{ row.name }}
                        <span class="block text-xs text-slate-600">
                            Demo account, cannot be changed
                        </span>
                    </template>
                </td>
                <td>{{ row.email }}</td>
                <td>{{ roleLabels[row.role] }}</td>
                <td>{{ row.organisation ?? 'Meridian' }}</td>
                <td><ActiveBadge :is-active="row.is_active" /></td>
            </tr>
        </tbody>
    </DataTable>
    <PaginationLinks :page="users" />
</template>
