import type { WritableComputedRef } from 'vue';
import { computed, ref } from 'vue';
import type { Option, OrderableProduct } from '@/types/domain';

export interface CartItem {
    product_id: number;
    quantity: number;
}

/** Products picked in the catalog for one new quote or order, so always from one vendor. */
export interface Cart {
    vendor: Option;
    items: CartItem[];
}

/** Adds to the quantity already picked. A cart of another vendor is replaced, so ask first. */
export function addToCart(
    cart: Cart | null,
    vendor: Option,
    item: CartItem,
): Cart {
    const items = cart?.vendor.id === vendor.id ? cart.items : [];
    const picked = items.find((other) => other.product_id === item.product_id);

    return {
        vendor,
        items: picked
            ? items.map((other) =>
                  other === picked
                      ? { ...other, quantity: other.quantity + item.quantity }
                      : other,
              )
            : [...items, item],
    };
}

/** What the cart holds for this vendor, without products that left the catalog since. */
export function orderableItems(
    cart: Cart | null,
    vendorId: number | undefined,
    products: OrderableProduct[],
): CartItem[] {
    const orderable = new Set(products.map((product) => product.id));

    return cart && cart.vendor.id === vendorId
        ? cart.items.filter((item) => orderable.has(item.product_id))
        : [];
}

/**
 * The cart of one user, kept until the browser tab closes. Prices are never stored.
 *
 * Saves in the setter, not a watcher, because the cart is cleared after a quote or order is saved, when
 * Inertia has already unmounted the page and stopped its watchers.
 */
export function useDraftCart(userId: number): WritableComputedRef<Cart | null> {
    const key = `draft-cart:${userId}`;
    const stored = sessionStorage.getItem(key);
    const cart = ref<Cart | null>(stored ? (JSON.parse(stored) as Cart) : null);

    return computed({
        get: () => cart.value,
        set: (value) => {
            cart.value = value;

            if (value) {
                sessionStorage.setItem(key, JSON.stringify(value));
            } else {
                sessionStorage.removeItem(key);
            }
        },
    });
}
