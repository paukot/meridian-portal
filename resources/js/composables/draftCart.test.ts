import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { effectScope } from 'vue';
import {
    addToCart,
    orderableItems,
    useDraftCart,
} from '@/composables/draftCart';

const apex = { id: 1, name: 'Apex' };
const borealis = { id: 2, name: 'Borealis' };

describe('addToCart', () => {
    it('collects products of one vendor and adds up repeated ones', () => {
        let cart = addToCart(null, apex, { product_id: 10, quantity: 2 });
        cart = addToCart(cart, apex, { product_id: 11, quantity: 1 });
        cart = addToCart(cart, apex, { product_id: 10, quantity: 3 });

        expect(cart).toEqual({
            vendor: apex,
            items: [
                { product_id: 10, quantity: 5 },
                { product_id: 11, quantity: 1 },
            ],
        });
    });

    it('starts over for another vendor', () => {
        const cart = addToCart(null, apex, { product_id: 10, quantity: 2 });

        expect(
            addToCart(cart, borealis, { product_id: 20, quantity: 1 }),
        ).toEqual({
            vendor: borealis,
            items: [{ product_id: 20, quantity: 1 }],
        });
    });
});

describe('useDraftCart', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('keeps one cart per user, and clears it after the page is gone', () => {
        const storage = new Map<string, string>();
        vi.stubGlobal('sessionStorage', {
            getItem: (key: string) => storage.get(key) ?? null,
            setItem: (key: string, value: string) => storage.set(key, value),
            removeItem: (key: string) => storage.delete(key),
        });
        const page = effectScope();
        const cart = page.run(() => useDraftCart(1))!;

        cart.value = addToCart(null, apex, { product_id: 10, quantity: 2 });

        expect(useDraftCart(1).value).toEqual(cart.value);
        expect(useDraftCart(2).value).toBeNull();

        page.stop();
        cart.value = null;

        expect(useDraftCart(1).value).toBeNull();
    });
});

it('gives a page only the items of its vendor that are still for sale', () => {
    const cart = {
        vendor: { id: 1, name: 'Apex' },
        items: [
            { product_id: 10, quantity: 2 },
            { product_id: 11, quantity: 1 },
        ],
    };
    const products = [
        { id: 10, sku: 'A', name: 'A', available: 5, prices: [] },
    ];

    expect(orderableItems(cart, 1, products)).toEqual([
        { product_id: 10, quantity: 2 },
    ]);
    expect(orderableItems(cart, 2, products)).toEqual([]);
    expect(orderableItems(null, 1, products)).toEqual([]);
});
