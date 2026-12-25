<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\ApproveQuoteController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\CancelOrderController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ConfirmOrderController;
use App\Http\Controllers\ConvertQuoteController;
use App\Http\Controllers\CreateShipmentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\RejectQuoteController;
use App\Http\Controllers\SubmitQuoteController;
use App\Http\Controllers\Vendor\PriceListController;
use App\Http\Controllers\Vendor\ProductController;
use App\Http\Controllers\Vendor\ProductStockController;
use App\Http\Controllers\Vendor\ProductTiersController;
use App\Http\Middleware\EnsureIdempotency;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('login.store');
    Route::post('/demo-login', DemoLoginController::class)
        ->middleware('throttle:20,1')
        ->name('demo-login');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/catalog', CatalogController::class)->name('catalog');

    Route::resource('quotes', QuoteController::class);
    Route::post('/quotes/{quote}/submit', SubmitQuoteController::class)->name('quotes.submit');
    Route::post('/quotes/{quote}/approve', ApproveQuoteController::class)->name('quotes.approve');
    Route::post('/quotes/{quote}/reject', RejectQuoteController::class)->name('quotes.reject');
    Route::post('/quotes/{quote}/convert', ConvertQuoteController::class)
        ->middleware(['role:buyer', EnsureIdempotency::class])
        ->name('quotes.convert');

    Route::get('/checkout', CheckoutController::class)->name('checkout');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('/orders', [OrderController::class, 'store'])
        ->middleware(['role:buyer', EnsureIdempotency::class])
        ->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/confirm', ConfirmOrderController::class)->name('orders.confirm');
    Route::post('/orders/{order}/shipments', CreateShipmentController::class)->name('orders.ship');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->name('orders.cancel');

    Route::middleware('role:vendor_manager')->prefix('vendor')->name('vendor.')->group(function (): void {
        Route::resource('products', ProductController::class)->except(['show', 'destroy']);
        Route::post('/products/{product}/stock', ProductStockController::class)->name('products.stock');
        Route::put('/products/{product}/tiers', ProductTiersController::class)->name('products.tiers');
        Route::resource('price-lists', PriceListController::class)
            ->parameters(['price-lists' => 'priceList'])
            ->except('show');
    });

    Route::middleware('role:finance_admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::resource('vendors', VendorController::class)->except(['show', 'destroy']);
        Route::resource('companies', CompanyController::class)->except(['show', 'destroy']);
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::get('/audit-logs', AuditLogController::class)->name('audit-logs');
    });
});
