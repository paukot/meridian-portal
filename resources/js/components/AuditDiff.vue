<script setup lang="ts">
import { computed } from 'vue';

type Values = Record<string, unknown> | null;

const props = defineProps<{
    oldValues: Values;
    newValues: Values;
    metadata: Values;
}>();

const fields = computed(() => [
    ...new Set([
        ...Object.keys(props.oldValues ?? {}),
        ...Object.keys(props.newValues ?? {}),
    ]),
]);

function show(values: Values, field: string): string {
    const value = values?.[field];

    if (value === undefined || value === null) {
        return '—';
    }

    return typeof value === 'string' ? value : JSON.stringify(value, null, 2);
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <table v-if="fields.length > 0" class="w-full text-left text-sm">
            <thead class="text-slate-600">
                <tr>
                    <th scope="col">Field</th>
                    <th scope="col">Before</th>
                    <th scope="col">After</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="field in fields" :key="field" class="align-top">
                    <th scope="row" class="font-mono text-xs">{{ field }}</th>
                    <td class="bg-rose-50">
                        <pre class="text-xs break-words whitespace-pre-wrap">{{
                            show(oldValues, field)
                        }}</pre>
                    </td>
                    <td class="bg-emerald-50">
                        <pre class="text-xs break-words whitespace-pre-wrap">{{
                            show(newValues, field)
                        }}</pre>
                    </td>
                </tr>
            </tbody>
        </table>
        <dl v-if="metadata" class="flex flex-wrap gap-x-6 gap-y-2 px-4 text-sm">
            <div v-for="(_, name) in metadata" :key="name">
                <dt class="inline text-slate-600">{{ name }}:</dt>
                <dd class="ml-1 inline">{{ show(metadata, name) }}</dd>
            </div>
        </dl>
    </div>
</template>
