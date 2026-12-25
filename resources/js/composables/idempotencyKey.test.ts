import { expect, it } from 'vite-plus/test';
import { useIdempotencyKey } from '@/composables/idempotencyKey';

const cart = (quantity: number) => ({ items: [{ product_id: 1, quantity }] });

it('keeps the key while the payload stays the same', () => {
    const keyFor = useIdempotencyKey();

    expect(keyFor(cart(2))).toBe(keyFor(cart(2)));
    expect(keyFor(cart(2))).toMatch(/^[0-9a-f-]{36}$/);
});

it('changes the key when the payload changes', () => {
    const keyFor = useIdempotencyKey();
    const first = keyFor(cart(2));

    expect(keyFor(cart(3))).not.toBe(first);
});

it('gives every page visit its own key, so the same cart can be ordered again', () => {
    expect(useIdempotencyKey()(cart(2))).not.toBe(useIdempotencyKey()(cart(2)));
});
