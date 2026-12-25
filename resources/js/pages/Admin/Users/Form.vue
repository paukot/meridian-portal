<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { primaryButton, secondaryButton } from '@/components/controls';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import { roleLabels } from '@/composables/roles';
import { index, store, update } from '@/routes/admin/users';
import type { Option } from '@/types/domain';
import type { UserRole } from '@/types/inertia';

type TenantOption = Option & { is_active: boolean };

const props = defineProps<{
    account: {
        id: number;
        name: string;
        email: string;
        role: UserRole;
        company_id: number | null;
        vendor_id: number | null;
        is_active: boolean;
    } | null;
    companies: TenantOption[];
    vendors: TenantOption[];
}>();

const page = usePage();
/** Admins cannot change their own role or deactivate themselves. */
const isOwnAccount = computed(
    () =>
        props.account !== null && props.account.id === page.props.auth.user?.id,
);

const form = useForm({
    name: props.account?.name ?? '',
    email: props.account?.email ?? '',
    role: props.account?.role ?? ('buyer' as UserRole),
    company_id: props.account?.company_id ?? null,
    vendor_id: props.account?.vendor_id ?? null,
    is_active: props.account?.is_active ?? true,
    password: '',
});

function submit(): void {
    if (props.account) {
        form.put(update.url(props.account.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <PageHeader :title="account ? account.name : 'New user'" />

    <form
        class="flex max-w-2xl flex-col gap-4 rounded-lg border border-slate-200 bg-white p-6"
        @submit.prevent="submit"
    >
        <FormField v-slot="{ field }" label="Name" :error="form.errors.name">
            <input
                v-bind="field"
                v-model="form.name"
                required
                maxlength="160"
                autocomplete="off"
            />
        </FormField>
        <FormField v-slot="{ field }" label="Email" :error="form.errors.email">
            <input
                v-bind="field"
                v-model="form.email"
                type="email"
                required
                maxlength="255"
                autocomplete="off"
            />
        </FormField>
        <FormField
            v-slot="{ field }"
            label="Role"
            :hint="
                isOwnAccount ? 'You cannot change your own role.' : undefined
            "
            :error="form.errors.role"
        >
            <select
                v-bind="field"
                v-model="form.role"
                required
                :disabled="isOwnAccount"
            >
                <option
                    v-for="(label, role) in roleLabels"
                    :key="role"
                    :value="role"
                >
                    {{ label }}
                </option>
            </select>
        </FormField>
        <FormField
            v-if="form.role === 'buyer'"
            v-slot="{ field }"
            label="Company"
            :error="form.errors.company_id"
        >
            <select v-bind="field" v-model="form.company_id" required>
                <option :value="null" disabled>Choose a company</option>
                <option
                    v-for="company in companies"
                    :key="company.id"
                    :value="company.id"
                >
                    {{ company.name
                    }}{{ company.is_active ? '' : ' (inactive)' }}
                </option>
            </select>
        </FormField>
        <FormField
            v-if="form.role === 'vendor_manager'"
            v-slot="{ field }"
            label="Vendor"
            :error="form.errors.vendor_id"
        >
            <select v-bind="field" v-model="form.vendor_id" required>
                <option :value="null" disabled>Choose a vendor</option>
                <option
                    v-for="vendor in vendors"
                    :key="vendor.id"
                    :value="vendor.id"
                >
                    {{ vendor.name }}{{ vendor.is_active ? '' : ' (inactive)' }}
                </option>
            </select>
        </FormField>
        <FormField
            v-slot="{ field }"
            :label="account ? 'New password' : 'Password'"
            :hint="
                account
                    ? 'Leave empty to keep the current password.'
                    : 'At least 8 characters. Share it with the user yourself; no email is sent.'
            "
            :error="form.errors.password"
        >
            <input
                v-bind="field"
                v-model="form.password"
                type="password"
                :required="!account"
                minlength="8"
                autocomplete="new-password"
            />
        </FormField>
        <div>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="form.is_active"
                    type="checkbox"
                    class="size-4"
                    :disabled="isOwnAccount"
                />
                Active: this user can log in
            </label>
            <p role="alert" class="mt-1 text-sm text-rose-700 empty:hidden">
                {{ form.errors.is_active }}
            </p>
        </div>
        <div class="flex justify-end gap-2">
            <Link :href="index.url()" :class="secondaryButton">Cancel</Link>
            <button
                type="submit"
                :class="primaryButton"
                :disabled="form.processing"
            >
                {{ account ? 'Save user' : 'Create user' }}
            </button>
        </div>
    </form>
</template>
