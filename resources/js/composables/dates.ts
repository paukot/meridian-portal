const LOCALE = 'en-GB';

const dateTime = new Intl.DateTimeFormat(LOCALE, {
    dateStyle: 'medium',
    timeStyle: 'medium',
    timeZone: 'UTC',
});

const date = new Intl.DateTimeFormat(LOCALE, {
    dateStyle: 'medium',
    timeZone: 'UTC',
});

/** Formats an ISO timestamp in UTC. Say so near where it is shown. */
export function formatDateTime(iso: string): string {
    return dateTime.format(new Date(iso));
}

export function formatDate(iso: string): string {
    return date.format(new Date(iso));
}

/** Formats the time left with its two largest units, e.g. `6d 23h`, `23h 5m` or `4m 9s`. */
export function formatRemaining(milliseconds: number): string {
    const seconds = Math.max(0, Math.floor(milliseconds / 1000));
    const units: [number, string][] = [
        [Math.floor(seconds / 86_400), 'd'],
        [Math.floor(seconds / 3_600) % 24, 'h'],
        [Math.floor(seconds / 60) % 60, 'm'],
        [seconds % 60, 's'],
    ];
    const largest = units.findIndex(([value]) => value > 0);

    return largest === -1
        ? '0s'
        : units
              .slice(largest, largest + 2)
              .map(([value, unit]) => `${value}${unit}`)
              .join(' ');
}
