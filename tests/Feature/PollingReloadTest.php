<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->company = Company::factory()->create();
    $this->vendor = Vendor::factory()->create();
    $this->buyer = User::factory()->for($this->company)->create();
    Product::factory()->for($this->vendor)->create();
    $this->quote = Quote::factory()->for($this->company)->for($this->vendor)->create(['created_by' => $this->buyer->id]);
});

it('skips the page queries when only the notifications are polled', function (string $url, string $table, string $role = 'buyer'): void {
    $user = $role === 'admin' ? User::factory()->financeAdmin()->create() : $this->buyer;
    $url = str_replace(['{vendor}', '{quote}'], [(string) $this->vendor->id, (string) $this->quote->id], $url);
    $queries = [];

    $this->actingAs($user)->get($url)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$queries): void {
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $page->reloadOnly('notifications', fn (AssertableInertia $reload) => $reload->has('notifications.unreadCount'));
    });

    expect($queries)->not->toBeEmpty()
        ->and(array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, "from \"{$table}\""))))->toBe([]);
})->with([
    'dashboard' => ['/dashboard', 'quotes'],
    'finance dashboard' => ['/dashboard', 'audit_logs', 'admin'],
    'catalog' => ['/catalog', 'products'],
    'checkout' => ['/checkout?vendor_id={vendor}', 'products'],
    'quote list' => ['/quotes', 'vendors'],
    'new quote' => ['/quotes/create?vendor_id={vendor}', 'products'],
    'quote' => ['/quotes/{quote}', 'audit_logs'],
    'quote editor' => ['/quotes/{quote}/edit', 'products'],
    'audit log' => ['/admin/audit-logs', 'audit_logs', 'admin'],
]);
