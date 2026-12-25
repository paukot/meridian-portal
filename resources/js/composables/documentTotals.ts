export interface DocumentTotals {
    subtotalCents: number;
    taxCents: number;
    totalCents: number;
}

/**
 * Previews the totals of unsaved lines, in whole cents. Mirrors App\Services\LinePricer, which
 * calculates the totals that are saved, and rounds VAT half up once per document.
 */
export function documentTotals(
    lineTotalsCents: number[],
    taxRateBps: number,
): DocumentTotals {
    const subtotalCents = lineTotalsCents.reduce(
        (sum, cents) => sum + cents,
        0,
    );
    const taxCents = Math.floor((subtotalCents * taxRateBps + 5_000) / 10_000);

    return { subtotalCents, taxCents, totalCents: subtotalCents + taxCents };
}
