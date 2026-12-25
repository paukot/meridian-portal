<script setup lang="ts">
import { Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { textLink } from '@/components/controls';
import NotificationList from '@/components/NotificationList.vue';
import { index } from '@/routes/notifications';

const page = usePage();
const root = useTemplateRef<HTMLElement>('root');
const trigger = useTemplateRef<HTMLButtonElement>('trigger');
const isOpen = ref(false);
const latest = computed(() => page.props.latestNotifications);
const unread = computed(() => page.props.notifications.unreadCount);

usePoll(30_000, { only: ['notifications'] }, { mode: 'rest' });

function loadLatest(): void {
    router.reload({ only: ['notifications', 'latestNotifications'] });
}

function toggle(): void {
    isOpen.value = !isOpen.value;

    if (isOpen.value) {
        loadLatest();
    }
}

function closeAndFocus(): void {
    isOpen.value = false;
    trigger.value?.focus();
}

function closeOutside(event: Event): void {
    if (!root.value?.contains(event.target as Node)) {
        isOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('pointerdown', closeOutside);
    document.addEventListener('focusin', closeOutside);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', closeOutside);
    document.removeEventListener('focusin', closeOutside);
});

watch(
    () => page.url,
    () => (isOpen.value = false),
);
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="closeAndFocus">
        <button
            ref="trigger"
            type="button"
            class="relative cursor-pointer rounded-md p-2 text-slate-700 hover:bg-slate-200"
            :aria-expanded="isOpen"
            :aria-label="
                unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'
            "
            data-testid="notification-bell"
            @click="toggle"
        >
            <Bell class="size-5" aria-hidden="true" />
            <span
                v-if="unread > 0"
                class="absolute -top-0.5 -right-0.5 min-w-5 rounded-full bg-rose-700 px-1 text-center text-xs leading-5 font-semibold text-white tabular-nums"
                data-testid="notification-unread-badge"
                >{{ unread > 99 ? '99+' : unread }}</span
            >
        </button>
        <section
            v-if="isOpen"
            aria-label="Latest notifications"
            class="absolute right-0 z-20 mt-1 w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg"
        >
            <div class="max-h-96 overflow-y-auto" aria-live="polite">
                <p
                    v-if="latest === undefined"
                    class="p-4 text-sm text-slate-600"
                >
                    Loading…
                </p>
                <p
                    v-else-if="latest.length === 0"
                    class="p-4 text-sm text-slate-600"
                >
                    You have no notifications.
                </p>
                <NotificationList v-else :entries="latest" />
            </div>
            <Link
                :href="index.url()"
                :class="textLink"
                class="block border-t border-slate-200 p-3 text-center text-sm"
                >All notifications</Link
            >
        </section>
    </div>
</template>
