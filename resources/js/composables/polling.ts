import { usePoll } from '@inertiajs/vue3';
import { watch } from 'vue';

/**
 * Reload some props of the current page for as long as `shouldPoll` returns true. Each reload waits
 * for the one before it, and polling slows down while the tab is in the background.
 */
export function usePolling(
    only: string[],
    shouldPoll: () => boolean,
    interval = 1500,
): void {
    const { start, stop } = usePoll(
        interval,
        { only },
        { autoStart: false, mode: 'rest' },
    );

    watch(shouldPoll, (isNeeded) => (isNeeded ? start() : stop()), {
        immediate: true,
    });
}
