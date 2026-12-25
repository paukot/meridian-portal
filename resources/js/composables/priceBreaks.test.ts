import { describe, expect, it } from 'vite-plus/test';
import { priceForQuantity } from '@/composables/priceBreaks';
import type { PriceBreak } from '@/types/domain';

const breaks: PriceBreak[] = [
    { min_quantity: 1, unit_price_cents: 10_000, source: 'base' },
    { min_quantity: 10, unit_price_cents: 9_000, source: 'volume_tier' },
    { min_quantity: 50, unit_price_cents: 8_000, source: 'volume_tier' },
];

describe('priceForQuantity', () => {
    it.each([
        [1, 10_000],
        [9, 10_000],
        [10, 9_000],
        [49, 9_000],
        [50, 8_000],
        [5_000, 8_000],
    ])('for %i units picks %i', (quantity, expected) => {
        expect(priceForQuantity(breaks, quantity)?.unit_price_cents).toBe(
            expected,
        );
    });

    it('shows the first price while the quantity is empty or zero', () => {
        expect(priceForQuantity(breaks, 0)?.unit_price_cents).toBe(10_000);
        expect(priceForQuantity(breaks, Number.NaN)?.unit_price_cents).toBe(
            10_000,
        );
    });
});
