import { computed, ref } from 'vue';

/**
 * The options of each line's product select. A product can only be chosen once, and only
 * the select in use lists every choice: the rest hold just their own product, so a long
 * form does not render the catalog once per line.
 */
export function useLineChoices<Product extends { id: number }>(
    items: () => { product_id: number | null }[],
    products: () => Product[],
) {
    const activeLine = ref<number | null>(null);
    const usedIds = computed(
        () => new Set(items().map((item) => item.product_id)),
    );
    const productsById = computed(
        () => new Map(products().map((product) => [product.id, product])),
    );

    function choicesFor(
        item: { product_id: number | null },
        line: number,
    ): Product[] {
        if (line !== activeLine.value) {
            const selected = productsById.value.get(item.product_id ?? 0);

            return selected ? [selected] : [];
        }

        return products().filter(
            (product) =>
                product.id === item.product_id ||
                !usedIds.value.has(product.id),
        );
    }

    return { activeLine, choicesFor };
}
