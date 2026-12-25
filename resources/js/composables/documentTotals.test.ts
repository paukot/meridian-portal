import { describe, expect, it } from 'vite-plus/test';
import { documentTotals } from '@/composables/documentTotals';

describe('documentTotals', () => {
    // The same cases as tests/Feature/Services/LinePricerTest.php, so the two cannot drift apart.
    it.each([
        [[10_000], 2_300, 2_300],
        [[1], 5_000, 1],
        [[1], 4_999, 0],
        [[333, 333, 333], 2_300, 230],
        [[10_000], 0, 0],
        [[99_999_999_999], 10_000, 99_999_999_999],
    ])('taxes %j at %i bps as %i', (lines, taxRateBps, taxCents) => {
        const subtotalCents = lines.reduce((sum, cents) => sum + cents, 0);

        expect(documentTotals(lines, taxRateBps)).toEqual({
            subtotalCents,
            taxCents,
            totalCents: subtotalCents + taxCents,
        });
    });

    it('is zero without lines', () => {
        expect(documentTotals([], 2_300).totalCents).toBe(0);
    });
});
