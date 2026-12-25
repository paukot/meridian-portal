export type PricingSource = 'price_list' | 'volume_tier' | 'base';

/** The unit price from `min_quantity` upwards, resolved by the server. */
export interface PriceBreak {
    min_quantity: number;
    unit_price_cents: number;
    source: PricingSource;
}

export interface VolumeTier {
    min_quantity: number;
    discount_bps: number;
}

export interface BillingAddress {
    street: string;
    city: string;
    postal_code: string;
    country: string;
}

export interface Option {
    id: number;
    name: string;
}
