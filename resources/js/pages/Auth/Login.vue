<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { demoLogin } from '@/routes';
import { store } from '@/routes/login';

const page = usePage();
const demo = computed(() => page.props.demo);
const isDemoLoginPending = ref(false);

const form = useForm({ email: '', password: '', remember: false });

const inputClass =
    'w-full rounded-md border border-slate-300 bg-white px-3 py-2 aria-invalid:border-rose-600';

function submit(): void {
    form.post(store.url(), { onError: () => form.reset('password') });
}

function loginAs(persona: string): void {
    router.post(
        demoLogin.url(),
        { persona },
        {
            onStart: () => (isDemoLoginPending.value = true),
            onFinish: () => (isDemoLoginPending.value = false),
        },
    );
}
</script>

<template>
    <Head title="Log in" />

    <h1 class="text-2xl font-semibold tracking-tight">Log in</h1>

    <form class="mt-6 flex flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-sm font-medium">Email</label>
            <input
                id="email"
                v-model="form.email"
                data-testid="login-email"
                type="email"
                autocomplete="username"
                required
                autofocus
                :aria-invalid="Boolean(form.errors.email)"
                aria-describedby="email-error"
                :class="inputClass"
            />
            <p id="email-error" role="alert" class="text-sm text-rose-700">
                {{ form.errors.email }}
            </p>
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-sm font-medium">Password</label>
            <input
                id="password"
                v-model="form.password"
                data-testid="login-password"
                type="password"
                autocomplete="current-password"
                required
                :aria-invalid="Boolean(form.errors.password)"
                aria-describedby="password-error"
                :class="inputClass"
            />
            <p id="password-error" role="alert" class="text-sm text-rose-700">
                {{ form.errors.password }}
            </p>
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input v-model="form.remember" type="checkbox" class="size-4" />
            Remember me
        </label>

        <button
            type="submit"
            data-testid="login-submit"
            :disabled="form.processing"
            class="cursor-pointer rounded-md bg-blue-600 px-4 py-2 font-medium text-white hover:bg-blue-700 disabled:cursor-default disabled:opacity-60"
        >
            Log in
        </button>
    </form>

    <section
        v-if="demo.enabled"
        aria-labelledby="demo-heading"
        class="mt-10 border-t border-slate-200 pt-6"
    >
        <h2 id="demo-heading" class="font-semibold">Try the demo</h2>
        <p class="mt-1 text-sm text-slate-600">
            Pick a role to log in without a password.
        </p>
        <div class="mt-4 flex flex-col gap-2">
            <button
                v-for="persona in demo.personas"
                :key="persona.slug"
                type="button"
                :data-testid="`demo-login-${persona.slug}`"
                :disabled="isDemoLoginPending"
                class="cursor-pointer rounded-md border border-slate-300 bg-white px-4 py-2.5 text-left hover:border-blue-600 disabled:cursor-default disabled:opacity-60"
                @click="loginAs(persona.slug)"
            >
                <span class="block text-sm font-medium">
                    {{ persona.label }}
                </span>
                <span class="block text-sm text-slate-600">
                    {{ persona.summary }}
                </span>
            </button>
        </div>
    </section>
</template>
