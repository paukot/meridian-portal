import type { PriceBreak } from '@/types/domain';

/**
 * Picks the server-resolved price that applies to a quantity: the break with the highest minimum
 * the quantity reaches. Anything below the first break uses the first break.
 */
export function priceForQuantity(
    breaks: PriceBreak[],
    quantity: number,
): PriceBreak | undefined {
    return (
        breaks.findLast((price) => price.min_quantity <= quantity) ?? breaks[0]
    );
}
