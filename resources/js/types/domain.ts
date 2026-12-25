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

export type QuoteStatus =
    | 'draft'
    | 'submitted'
    | 'approved'
    | 'rejected'
    | 'converted'
    | 'expired';

export type OrderStatus =
    | 'pending_confirmation'
    | 'confirmed'
    | 'partially_fulfilled'
    | 'fulfilled'
    | 'cancelled'
    | 'expired';

export type InvoiceStatus =
    | 'generating'
    | 'issued'
    | 'paid'
    | 'overdue'
    | 'void';

export type BulkImportStatus =
    | 'pending'
    | 'processing'
    | 'completed'
    | 'completed_with_warnings'
    | 'failed';

export type BulkImportRowStatus = 'valid' | 'invalid';

export type ReservationStatus =
    | 'active'
    | 'committed'
    | 'consumed'
    | 'released'
    | 'expired';

/** A product an order was refused for. */
export interface StockShortage {
    product_id: number;
    sku: string;
    requested: number;
    available: number;
}

export interface CreditExposure {
    /** 0 means unlimited. */
    limit_cents: number;
    exposure_cents: number;
    /** Null when the limit is unlimited. */
    available_cents: number | null;
}

export interface VendorTerms extends Option {
    currency: string;
    default_tax_rate_bps: number;
}

/** A product a buyer can put on a quote, with their own prices. */
export interface OrderableProduct {
    id: number;
    sku: string;
    name: string;
    available: number;
    prices: PriceBreak[];
}

export interface TimelineEntry {
    id: number;
    event: string;
    /** Null for work done by the system. */
    actor: string | null;
    created_at: string;
}

/** Mirrors App\Notifications\PortalNotification::toArray(). */
export interface PortalNotification {
    id: string;
    event: string;
    title: string;
    body: string;
    entity_type: string;
    entity_id: number;
    action_url: string;
    download_url?: string;
    read_at: string | null;
    created_at: string;
}
