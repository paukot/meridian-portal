/**
 * Gives the `Idempotency-Key` for a request that places an order. Repeating the same payload, by a
 * double click or after a lost response, keeps the key, so the server returns the first order.
 */
export function useIdempotencyKey(): (payload: unknown) => string {
    let fingerprint: string | undefined;
    let key = '';

    return (payload) => {
        const next = JSON.stringify(payload);

        if (next !== fingerprint) {
            fingerprint = next;
            key = crypto.randomUUID();
        }

        return key;
    };
}
