<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Support\Number;

class OrderConfirmedNotification extends PortalNotification
{
    public function __construct(private readonly Order $order) {}

    protected function event(): string
    {
        return 'order.confirmed';
    }

    protected function title(): string
    {
        return "Order {$this->order->number} confirmed";
    }

    protected function body(): string
    {
        return "{$this->order->company->name} ordered goods worth ".Number::currency($this->order->total_cents / 100, $this->order->currency)." from {$this->order->vendor->name}.";
    }

    protected function entity(): Order
    {
        return $this->order;
    }

    protected function actionUrl(): string
    {
        return route('orders.show', $this->order, absolute: false);
    }
}
