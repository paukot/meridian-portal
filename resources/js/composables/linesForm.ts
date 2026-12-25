import type { InertiaForm } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import type { CartItem } from '@/composables/draftCart';

export interface Line {
    product_id: number | null;
    /** An empty number input gives an empty string. */
    quantity: number | '';
}

export interface LinesFormData {
    vendor_id: number;
    notes: string;
    items: Line[];
}

export type LinesForm = InertiaForm<LinesFormData>;

/** The form behind LinesEditor.vue, for a quote or an order of one vendor. */
export function useLinesForm(
    vendorId: number,
    items: CartItem[],
    notes = '',
): LinesForm {
    return useForm<LinesFormData>({
        vendor_id: vendorId,
        notes,
        items:
            items.length > 0
                ? items.map(({ product_id, quantity }) => ({
                      product_id,
                      quantity,
                  }))
                : [{ product_id: null, quantity: 1 }],
    });
}
