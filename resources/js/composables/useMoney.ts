const LOCALE = 'en-US';

/** Formats integer minor units, e.g. `(1999, 'USD')` as `$19.99`. */
export function formatMoney(cents: number, currency: string): string {
    return new Intl.NumberFormat(LOCALE, {
        style: 'currency',
        currency,
    }).format(cents / 100);
}

/**
 * Parses a price such as `"19.99"` into integer minor units without floating-point math.
 *
 * @throws {RangeError} when the input is not a plain amount with at most two decimals.
 */
export function parseMajorToCents(input: string): number {
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(input.trim());

    if (!match) {
        throw new RangeError(`"${input}" is not a valid amount.`);
    }

    const cents = Number(`${match[1]}${(match[2] ?? '').padEnd(2, '0')}`);

    if (!Number.isSafeInteger(cents)) {
        throw new RangeError(`"${input}" is too large.`);
    }

    return cents;
}

/** Formats basis points, e.g. `2300` as `23%` and `1250` as `12.5%`. */
export function formatBps(bps: number): string {
    return new Intl.NumberFormat(LOCALE, {
        style: 'percent',
        maximumFractionDigits: 2,
    }).format(bps / 10000);
}

export function useMoney() {
    return { formatMoney, parseMajorToCents, formatBps };
}
