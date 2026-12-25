<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\BulkImports\InitiateBulkImportAction;
use App\Actions\Invoices\MarkInvoicePaidAction;
use App\Actions\Invoices\MarkOverdueInvoicesAction;
use App\Actions\Orders\CancelOrderAction;
use App\Actions\Orders\ConvertQuoteToOrderAction;
use App\Actions\Orders\CreateShipmentAction;
use App\Actions\Orders\PlaceDirectOrderAction;
use App\Actions\Quotes\RejectQuoteAction;
use App\Data\RequestedLinesData;
use App\Data\ShipmentData;
use App\Enums\DemoPersona;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\Concerns\RunsJobsInline;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Six weeks of trading on top of BasePortalSeeder, so every screen of the public demo has content
 * (ADR-013). Everything goes through the real actions at a past time, which gives the documents real
 * prices, audit trails, notifications and PDF files.
 *
 * Runs in images built without dev dependencies, so it must not use factories or fake().
 */
class DemoPortalSeeder extends Seeder
{
    use RunsJobsInline;

    private const string IMPORT_FILE = <<<'CSV'
        sku,quantity,notes
        VALVE-200,24,Restock for Baltimore
        GASKET-050,300,
        BEARING-6205,250,
        VALVE-900,10,Old catalog number
        FILTER-010,ten,
        GASKET-050,50,Second warehouse
        CSV;

    public function __construct(
        private readonly QuoteBuilder $quotes,
        private readonly RejectQuoteAction $rejectQuote,
        private readonly ConvertQuoteToOrderAction $convertQuote,
        private readonly PlaceDirectOrderAction $placeOrder,
        private readonly CreateShipmentAction $createShipment,
        private readonly CancelOrderAction $cancelOrder,
        private readonly MarkInvoicePaidAction $markPaid,
        private readonly MarkOverdueInvoicesAction $markOverdue,
        private readonly InitiateBulkImportAction $initiateImport,
    ) {}

    public function run(): void
    {
        $this->withJobsInline(function (): void {
            $acme = $this->user(DemoPersona::BuyerA);
            $globex = $this->user(DemoPersona::BuyerB);
            $manager = $this->user(DemoPersona::VendorManager);

            $this->seedOverdueOrder($acme, $manager);
            $this->seedPaidOrder($acme, $manager);
            $this->seedRejectedQuote($globex, $manager);
            $this->seedShippedOrder($globex, $manager);
            $this->seedCancelledOrder($globex, $manager);
            $this->seedPartlyShippedOrder($acme, $manager);
            $this->seedImport($acme, $manager);
            $this->seedOpenQuotes($acme, $globex, $manager);
            $this->seedOrderOnHold($acme, $manager);

            DatabaseNotification::query()
                ->where('created_at', '<', now()->subDays(3))
                ->update(['read_at' => now()->subDays(3)]);
        });
    }

    private function seedOverdueOrder(User $buyer, User $manager): void
    {
        $order = $this->at(41, fn (): Order => $this->order($buyer, $manager, ['PUMP-110' => 6, 'VALVE-400' => 10], 'Pump room, building 2'));
        $this->at(38, fn () => $this->ship($manager, $order, 'DHL Freight', 'DHL-448120'));

        // The payment term is 30 days, so the invoice became overdue 11 days ago.
        $this->at(10, fn (): int => $this->markOverdue->execute());
    }

    private function seedPaidOrder(User $buyer, User $manager): void
    {
        $order = $this->at(25, fn (): Order => $this->order($buyer, $manager, ['BEARING-6205' => 500, 'GASKET-050' => 400]));
        $this->at(23, fn () => $this->ship($manager, $order, 'UPS Freight', 'UPS-90311'));
        $this->at(12, fn (): Invoice => $this->markPaid->execute($this->user(DemoPersona::FinanceAdmin), $this->invoiceOf($order)));
    }

    private function seedRejectedQuote(User $buyer, User $manager): void
    {
        $quote = $this->at(16, fn () => $this->quotes->submitted($buyer, $manager, $this->lines(['MOTOR-300' => 12])));
        $this->at(15, fn () => $this->rejectQuote->execute($manager, $quote, 'This motor is out of stock until next quarter.'));
    }

    private function seedShippedOrder(User $buyer, User $manager): void
    {
        $order = $this->at(12, fn (): Order => $this->order($buyer, $manager, ['BEARING-6205' => 200, 'VALVE-200' => 12]));
        $this->at(11, fn () => $this->ship($manager, $order, 'DHL Freight', 'DHL-451877'));
    }

    private function seedCancelledOrder(User $buyer, User $manager): void
    {
        $order = $this->at(8, fn (): Order => $this->order($buyer, $manager, ['PUMP-110' => 2]));
        $this->at(7, fn (): Order => $this->cancelOrder->execute($buyer, $order, 'Project postponed'));
    }

    private function seedPartlyShippedOrder(User $buyer, User $manager): void
    {
        $order = $this->at(6, fn (): Order => $this->order($buyer, $manager, ['VALVE-200' => 60, 'BEARING-6205' => 300], 'Ship valves first'));
        $this->at(4, fn () => $this->ship($manager, $order, 'DHL Freight', 'DHL-453002', ['VALVE-200' => 40]));
    }

    private function seedImport(User $buyer, User $manager): void
    {
        $disk = Storage::disk('local');
        $disk->put('demo-import.csv', self::IMPORT_FILE);

        $this->at(2, fn () => $this->initiateImport->execute(
            $buyer,
            $this->companyOf($buyer),
            $this->vendorOf($manager),
            $disk->path('demo-import.csv'),
            'baltimore-restock.csv',
        ));

        $disk->delete('demo-import.csv');
    }

    private function seedOpenQuotes(User $acme, User $globex, User $manager): void
    {
        $this->at(1, fn () => $this->quotes->approved($acme, $manager, $this->lines(['PUMP-220' => 3]), 'Drainage upgrade'));
        $this->at(1, fn () => $this->quotes->draft($acme, $manager, $this->lines(['FILTER-010' => 4, 'GASKET-050' => 150])));
        $this->at(0, fn () => $this->quotes->submitted($acme, $manager, $this->lines(['VALVE-400' => 20, 'GASKET-050' => 500]), 'Needed by the end of the month'));
        $this->at(0, fn () => $this->quotes->submitted($globex, $manager, $this->lines(['VALVE-200' => 50])));
    }

    /**
     * A normal hold ends after 30 minutes. This one lasts until the next nightly reset, so visitors
     * always find an order to confirm.
     */
    private function seedOrderOnHold(User $buyer, User $manager): void
    {
        $order = $this->placeOrder->execute(
            $buyer,
            $this->companyOf($buyer),
            $this->vendorOf($manager),
            new RequestedLinesData($this->lines(['VALVE-400' => 8]), 'Please confirm today'),
            'demo-order-on-hold',
        );
        $order->stockReservations()->update(['expires_at' => now()->addHours(25)]);
    }

    /**
     * An approved quote turned into a confirmed order with an issued invoice.
     *
     * @param  array<string, int>  $quantities  Keyed by SKU.
     */
    private function order(User $buyer, User $manager, array $quantities, ?string $notes = null): Order
    {
        $quote = $this->quotes->approved($buyer, $manager, $this->lines($quantities), $notes);

        return $this->convertQuote->execute($buyer, $quote, "demo-{$quote->number}");
    }

    /**
     * @param  array<string, int>|null  $quantities  Keyed by SKU. Null ships everything.
     */
    private function ship(User $manager, Order $order, string $carrier, string $trackingNumber, ?array $quantities = null): void
    {
        $units = [];

        foreach ($order->items()->get() as $item) {
            $quantity = $quantities === null ? $item->quantity : ($quantities[$item->sku_snapshot] ?? 0);

            if ($quantity > 0) {
                $units[$item->id] = $quantity;
            }
        }

        $this->createShipment->execute($manager, $order, new ShipmentData($units, $carrier, $trackingNumber, null));
    }

    /**
     * Run the callback as if it were 09:30 the given number of days ago, or two hours ago for 0 days.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function at(int $daysAgo, Closure $callback): mixed
    {
        $time = $daysAgo === 0
            ? CarbonImmutable::now()->subHours(2)
            : CarbonImmutable::now()->subDays($daysAgo)->setTime(9, 30);

        return Carbon::withTestNow($time, $callback);
    }

    /**
     * @param  array<string, int>  $quantities  Keyed by SKU.
     * @return array<int, int> Keyed by product ID.
     */
    private function lines(array $quantities): array
    {
        $ids = Product::query()->whereIn('sku', array_keys($quantities))->pluck('id', 'sku');
        $lines = [];

        foreach ($quantities as $sku => $quantity) {
            $lines[$ids[$sku]] = $quantity;
        }

        return $lines;
    }

    private function user(DemoPersona $persona): User
    {
        return User::query()->where('email', $persona->email())->sole();
    }

    private function companyOf(User $buyer): Company
    {
        return Company::query()->findOrFail($buyer->company_id);
    }

    private function vendorOf(User $manager): Vendor
    {
        return Vendor::query()->findOrFail($manager->vendor_id);
    }

    private function invoiceOf(Order $order): Invoice
    {
        return Invoice::query()->where('order_id', $order->id)->sole();
    }
}
