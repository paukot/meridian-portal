import { beforeEach, expect, it, vi } from 'vite-plus/test';
import { nextTick, ref } from 'vue';
import { usePolling } from '@/composables/polling';

const { start, stop, usePoll } = vi.hoisted(() => {
    const start = vi.fn();
    const stop = vi.fn();

    return { start, stop, usePoll: vi.fn(() => ({ start, stop })) };
});

vi.mock('@inertiajs/vue3', () => ({ usePoll }));

beforeEach(() => vi.clearAllMocks());

it('polls only the given props until the condition ends', async () => {
    const status = ref('generating');

    usePolling(['invoice'], () => status.value === 'generating');

    expect(usePoll).toHaveBeenCalledWith(
        1500,
        { only: ['invoice'] },
        expect.objectContaining({ autoStart: false }),
    );
    expect(start).toHaveBeenCalledOnce();

    status.value = 'issued';
    await nextTick();

    expect(stop).toHaveBeenCalledOnce();
    expect(start).toHaveBeenCalledOnce();
});

it('does not poll a finished document', () => {
    usePolling(['invoice'], () => false);

    expect(start).not.toHaveBeenCalled();
});
