<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;

it('does not name a deactivated vendor to a buyer who posts its ID', function (string $url, Closure $payload): void {
    $buyer = User::factory()->for(Company::factory())->create();
    $vendor = Vendor::factory()->create(['name' => 'Hidden Vendor Ltd', 'is_active' => false]);
    $product = Product::factory()->for($vendor)->create();

    $this->actingAs($buyer)
        ->postJson($url, $payload($vendor, $product), ['Idempotency-Key' => (string) str()->uuid()])
        ->assertUnprocessable()
        ->assertJson(['error' => 'party_inactive'])
        ->assertDontSee('Hidden Vendor');
})->with([
    'quote' => ['/quotes', fn (Vendor $vendor, Product $product): array => [
        'vendor_id' => $vendor->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]],
    'order' => ['/orders', fn (Vendor $vendor, Product $product): array => [
        'vendor_id' => $vendor->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
    ]],
    'bulk import' => ['/bulk-imports', fn (Vendor $vendor, Product $product): array => [
        'vendor_id' => $vendor->id, 'file' => UploadedFile::fake()->createWithContent('order.csv', "sku,quantity\n{$product->sku},1\n"),
    ]],
]);
