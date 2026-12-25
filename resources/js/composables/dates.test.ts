import { describe, expect, it } from 'vite-plus/test';
import { formatDateTime, formatRemaining } from '@/composables/dates';

const SECOND = 1_000;
const MINUTE = 60 * SECOND;
const HOUR = 60 * MINUTE;
const DAY = 24 * HOUR;

describe('formatRemaining', () => {
    it.each([
        [7 * DAY, '7d 0h'],
        [7 * DAY - SECOND, '6d 23h'],
        [DAY - SECOND, '23h 59m'],
        [HOUR, '1h 0m'],
        [4 * MINUTE + 9 * SECOND, '4m 9s'],
        [9 * SECOND, '9s'],
        [0, '0s'],
        [-MINUTE, '0s'],
    ])('formats %i ms as %s', (milliseconds, expected) => {
        expect(formatRemaining(milliseconds)).toBe(expected);
    });
});

it('shows timestamps in UTC', () => {
    expect(formatDateTime('2026-06-15T23:30:00+02:00')).toContain('21:30:00');
});
