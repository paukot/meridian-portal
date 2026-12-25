<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { dangerButton, secondaryButton } from '@/components/controls';
import ModalDialog from '@/components/ModalDialog.vue';
import { demoLogin, demoReset, logout } from '@/routes';

const page = usePage();
const demo = computed(() => page.props.demo);
const user = computed(() => page.props.auth.user);
const activePersona = computed(() =>
    demo.value.personas.find((persona) => persona.email === user.value?.email),
);
const isSwitching = ref(false);
const isResetOpen = ref(false);
const isResetting = ref(false);

/** Demo login is guests-only, so sign out first and then sign in as the chosen persona. */
function switchTo(event: Event): void {
    const persona = (event.target as HTMLSelectElement).value;

    isSwitching.value = true;
    router.post(
        logout.url(),
        {},
        {
            onSuccess: () => router.post(demoLogin.url(), { persona }),
            onFinish: () => (isSwitching.value = false),
        },
    );
}

function reset(): void {
    isResetting.value = true;
    router.post(
        demoReset.url(),
        {},
        {
            onFinish: () => {
                isResetting.value = false;
                isResetOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <div
        v-if="demo.enabled"
        data-testid="demo-banner"
        class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 bg-amber-100 px-4 py-2 text-sm text-amber-950 lg:px-8"
    >
        <p>
            <span class="font-semibold">Demo</span>
            · {{ activePersona?.label ?? user?.email }}
            <template v-if="demo.resetEnabled">
                · Resets daily at {{ demo.resetAtUtc }} UTC ·
                <button
                    type="button"
                    data-testid="demo-reset"
                    class="cursor-pointer font-medium underline hover:no-underline"
                    @click="isResetOpen = true"
                >
                    Reset now
                </button>
            </template>
        </p>
        <label class="flex items-center gap-2">
            <span>Switch demo role</span>
            <select
                data-testid="demo-role-switcher"
                class="rounded-md border border-amber-300 bg-white px-2 py-1 disabled:opacity-60"
                :value="activePersona?.slug ?? ''"
                :disabled="isSwitching"
                @change="switchTo"
            >
                <option v-if="!activePersona" value="" disabled>
                    Choose a role
                </option>
                <option
                    v-for="persona in demo.personas"
                    :key="persona.slug"
                    :value="persona.slug"
                >
                    {{ persona.label }}
                </option>
            </select>
        </label>
        <ModalDialog v-model:open="isResetOpen" title="Reset the demo?">
            <p class="mt-2 text-sm text-slate-700">
                All data goes back to the starting point. This logs out every
                visitor, including you, and takes a few seconds.
            </p>
            <div class="mt-6 flex justify-end gap-2">
                <button
                    type="button"
                    :class="secondaryButton"
                    :disabled="isResetting"
                    @click="isResetOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    data-testid="demo-reset-confirm"
                    :class="dangerButton"
                    :disabled="isResetting"
                    @click="reset"
                >
                    {{ isResetting ? 'Resetting…' : 'Reset demo' }}
                </button>
            </div>
        </ModalDialog>
    </div>
</template>
