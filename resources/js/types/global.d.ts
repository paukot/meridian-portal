import type { SharedProps } from '@/types/inertia';

declare global {
    /** The `VITE_*` values this app reads; the rest of `import.meta` comes from vite/client. */
    interface ImportMetaEnv {
        readonly VITE_APP_NAME?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
