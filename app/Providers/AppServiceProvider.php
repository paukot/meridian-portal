<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\DocumentNumberGenerator;
use App\Contracts\InvoicePdfRenderer;
use App\Models\BulkImport;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\DompdfInvoiceRenderer;
use App\Services\SequenceDocumentNumberGenerator;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DocumentNumberGenerator::class, SequenceDocumentNumberGenerator::class);
        $this->app->bind(InvoicePdfRenderer::class, DompdfInvoiceRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Audit logs and notifications store these short names, so renaming a class cannot orphan rows.
        Relation::enforceMorphMap([
            'quote' => Quote::class,
            'order' => Order::class,
            'shipment' => Shipment::class,
            'invoice' => Invoice::class,
            'product' => Product::class,
            'price_list' => PriceList::class,
            'vendor' => Vendor::class,
            'company' => Company::class,
            'user' => User::class,
            'bulk_import' => BulkImport::class,
        ]);
    }
}
