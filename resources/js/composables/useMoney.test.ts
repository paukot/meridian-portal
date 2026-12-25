import { describe, expect, it } from 'vite-plus/test';
import {
    formatBps,
    formatMoney,
    parseMajorToCents,
} from '@/composables/useMoney';

describe('formatMoney', () => {
    it.each([
        [1999, 'USD', '$19.99'],
        [123456, 'EUR', '€1,234.56'],
        [5, 'USD', '$0.05'],
        [1250, 'PLN', 'PLN 12.50'],
    ])('formats %i %s as %s', (cents, currency, expected) => {
        // Intl separates currency codes with a non-breaking space.
        expect(formatMoney(cents, currency).replace(/\u00a0/g, ' ')).toBe(
            expected,
        );
    });
});

describe('parseMajorToCents', () => {
    it.each([
        ['19.99', 1999],
        ['0.10', 10],
        ['0.1', 10],
        ['12', 1200],
        [' 7.05 ', 705],
    ])('parses %s to %i', (input, expected) => {
        expect(parseMajorToCents(input)).toBe(expected);
    });

    it.each(['', 'abc', '-5', '1.999', '1,50', '1.', '.5', '1e3'])(
        'rejects %j',
        (input) => {
            expect(() => parseMajorToCents(input)).toThrow(RangeError);
        },
    );

    it('rejects amounts beyond the safe integer range', () => {
        expect(() => parseMajorToCents('99999999999999999')).toThrow(
            RangeError,
        );
    });
});

describe('formatBps', () => {
    it.each([
        [2300, '23%'],
        [1000, '10%'],
        [1250, '12.5%'],
        [825, '8.25%'],
        [0, '0%'],
    ])('formats %i as %s', (bps, expected) => {
        expect(formatBps(bps)).toBe(expected);
    });
});
