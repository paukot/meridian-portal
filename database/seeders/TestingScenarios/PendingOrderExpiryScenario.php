<?php

declare(strict_types=1);

namespace Database\Seeders\TestingScenarios;

use App\Actions\Orders\PlaceDirectOrderAction;
use App\Data\RequestedLinesData;
use App\Enums\DemoPersona;
use App\Models\Company;
use Illuminate\Support\Str;

/**
 * Buyer A's unconfirmed order holds 4 of 5 units until the hold expires.
 */
class PendingOrderExpiryScenario extends Scenario
{
    private const int STOCK = 5;

    private const int HELD = 4;

    public function __construct(private readonly PlaceDirectOrderAction $placeOrder) {}

    public function build(array $overrides): array
    {
        $product = $this->product('HOLD-SKU-001', 'Hold test bracket', 2_000, self::STOCK);
        $buyer = $this->user(DemoPersona::BuyerA);
        $order = $this->placeOrder->execute(
            $buyer,
            Company::query()->findOrFail($buyer->company_id),
            $this->vendor(),
            new RequestedLinesData([$product->id => self::HELD], null),
            Str::uuid()->toString(),
        );

        return [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'order_id' => $order->id,
            'order_number' => $order->number,
            'stock_on_hand' => self::STOCK,
            'reserved_quantity' => self::HELD,
        ];
    }
}
