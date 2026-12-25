import { createInertiaApp } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

const appName = import.meta.env.VITE_APP_NAME || 'Meridian B2B';

void createInertiaApp({
    title: (title: string) => (title ? `${title} · ${appName}` : appName),
    layout: (name: string) =>
        name.startsWith('Auth/') ? GuestLayout : AppLayout,
    progress: {
        color: '#2563eb',
    },
});
