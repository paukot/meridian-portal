import { describe, expect, it } from 'vite-plus/test';
import { useLineChoices } from './lineChoices';

const products = [{ id: 1 }, { id: 2 }, { id: 3 }];
const first = { product_id: 1 };
const second = { product_id: 2 };
const empty = { product_id: null };

describe('useLineChoices', () => {
    const { activeLine, choicesFor } = useLineChoices(
        () => [first, second, empty],
        () => products,
    );

    it('lists only the chosen product on a select that is not in use', () => {
        expect(choicesFor(first, 0)).toEqual([{ id: 1 }]);
        expect(choicesFor(empty, 2)).toEqual([]);
    });

    it('lists every product no other line uses on the select in use', () => {
        activeLine.value = 0;

        expect(choicesFor(first, 0)).toEqual([{ id: 1 }, { id: 3 }]);
        expect(choicesFor(second, 1)).toEqual([{ id: 2 }]);
    });
});
