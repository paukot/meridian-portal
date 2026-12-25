<?php

declare(strict_types=1);

use App\Models\BulkImport;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * One user per role in the tenants under test, plus a buyer and a vendor manager from elsewhere.
 *
 * @return array{buyer: User, vendor: User, finance: User, otherBuyer: User, otherVendor: User}
 */
function policyUsers(Company $company, Vendor $vendor): array
{
    return [
        'buyer' => User::factory()->for($company)->create(),
        'vendor' => User::factory()->vendorManager($vendor)->create(),
        'finance' => User::factory()->financeAdmin()->create(),
        'otherBuyer' => User::factory()->create(),
        'otherVendor' => User::factory()->vendorManager()->create(),
    ];
}

/**
 * The HTTP status each user would get, in the order of policyUsers().
 *
 * @param  array<string, User>  $users
 * @param  Model|class-string<Model>  $target
 * @return list<int>
 */
function policyStatuses(array $users, string $ability, Model|string $target): array
{
    return array_values(array_map(function (User $user) use ($ability, $target): int {
        $response = Gate::forUser($user)->inspect($ability, $target);

        return $response->allowed() ? 200 : ($response->status() ?? 403);
    }, $users));
}

// Columns: buyer, vendor manager, finance admin, buyer of another company, manager of another vendor.
it('answers for a record', function (string $model, string $state, string $ability, array $expected): void {
    $company = Company::factory()->create();
    $vendor = Vendor::factory()->create();
    $factory = $state === '' ? $model::factory() : $model::factory()->{$state}();
    $record = $factory->create(['company_id' => $company->id, 'vendor_id' => $vendor->id]);

    expect(policyStatuses(policyUsers($company, $vendor), $ability, $record))->toBe($expected);
})->with([
    'draft quote: view' => [Quote::class, '', 'view', [200, 404, 200, 404, 404]],
    'draft quote: update' => [Quote::class, '', 'update', [200, 404, 403, 404, 404]],
    'draft quote: delete' => [Quote::class, '', 'delete', [200, 404, 403, 404, 404]],
    'draft quote: submit' => [Quote::class, '', 'submit', [200, 404, 403, 404, 404]],
    'draft quote: approve' => [Quote::class, '', 'approve', [403, 404, 403, 404, 404]],
    'submitted quote: view' => [Quote::class, 'submitted', 'view', [200, 200, 200, 404, 404]],
    'submitted quote: approve' => [Quote::class, 'submitted', 'approve', [403, 200, 403, 404, 404]],
    'submitted quote: reject' => [Quote::class, 'submitted', 'reject', [403, 200, 403, 404, 404]],
    'approved quote: convert' => [Quote::class, 'approved', 'convert', [200, 403, 403, 404, 404]],
    'order: view' => [Order::class, '', 'view', [200, 200, 200, 404, 404]],
    'order: confirm' => [Order::class, '', 'confirm', [403, 200, 403, 404, 404]],
    'order: ship' => [Order::class, 'confirmed', 'ship', [403, 200, 403, 404, 404]],
    'order: cancel' => [Order::class, '', 'cancel', [200, 200, 403, 404, 404]],
    'invoice: view' => [Invoice::class, 'issued', 'view', [200, 200, 200, 404, 404]],
    'invoice: download' => [Invoice::class, 'issued', 'download', [200, 200, 200, 404, 404]],
    'invoice: mark paid' => [Invoice::class, 'issued', 'markPaid', [403, 200, 200, 404, 404]],
    'invoice: void' => [Invoice::class, 'issued', 'void', [403, 200, 200, 404, 404]],
    'bulk import: view' => [BulkImport::class, '', 'view', [200, 403, 403, 404, 403]],
    'bulk import: convert' => [BulkImport::class, 'completed', 'convert', [200, 403, 403, 404, 403]],
    'price list: view' => [PriceList::class, '', 'view', [403, 200, 403, 403, 404]],
    'price list: update' => [PriceList::class, '', 'update', [403, 200, 403, 403, 404]],
    'price list: delete' => [PriceList::class, '', 'delete', [403, 200, 403, 403, 404]],
]);

it('answers for a product', function (string $ability, array $expected): void {
    $product = Product::factory()->create();
    $users = policyUsers(Company::factory()->create(), $product->vendor);

    expect(policyStatuses($users, $ability, $product))->toBe($expected);
})->with([
    ['view', [200, 200, 200, 200, 404]],
    ['update', [403, 200, 403, 403, 404]],
    ['delete', [403, 200, 403, 403, 404]],
    ['adjustStock', [403, 200, 403, 403, 404]],
    ['syncTiers', [403, 200, 403, 403, 404]],
]);

it('hides products outside the buyer\'s catalog', function (Closure $product): void {
    $buyer = User::factory()->create();

    expect(policyStatuses([$buyer], 'view', $product()))->toBe([404]);
})->with([
    'inactive product' => fn () => Product::factory()->inactive()->create(),
    'inactive vendor' => fn () => Product::factory()->for(Vendor::factory()->inactive())->create(),
    'other currency' => fn () => Product::factory()->for(Vendor::factory()->state(['currency' => 'EUR']))->create(['currency' => 'EUR']),
]);

it('lets only finance admins manage tenants and accounts', function (Closure $record, string $ability): void {
    $users = policyUsers(Company::factory()->create(), Vendor::factory()->create());

    expect(policyStatuses($users, $ability, $record()))->toBe([403, 403, 200, 403, 403]);
})->with([
    'vendor' => fn () => Vendor::factory()->create(),
    'company' => fn () => Company::factory()->create(),
    'user' => fn () => User::factory()->create(),
])->with(['view', 'update', 'delete']);

it('answers for lists and new records', function (string $model, string $ability, array $expected): void {
    $users = policyUsers(Company::factory()->create(), Vendor::factory()->create());

    expect(array_slice(policyStatuses($users, $ability, $model), 0, 3))->toBe($expected);
})->with([
    [Quote::class, 'viewAny', [200, 200, 200]],
    [Quote::class, 'create', [200, 403, 403]],
    [Order::class, 'viewAny', [200, 200, 200]],
    [Order::class, 'create', [200, 403, 403]],
    [Invoice::class, 'viewAny', [200, 200, 200]],
    [BulkImport::class, 'viewAny', [200, 403, 403]],
    [BulkImport::class, 'create', [200, 403, 403]],
    [Product::class, 'viewAny', [200, 200, 200]],
    [Product::class, 'create', [403, 200, 403]],
    [PriceList::class, 'viewAny', [403, 200, 403]],
    [PriceList::class, 'create', [403, 200, 403]],
    [Vendor::class, 'viewAny', [403, 403, 200]],
    [Vendor::class, 'create', [403, 403, 200]],
    [Company::class, 'viewAny', [403, 403, 200]],
    [Company::class, 'create', [403, 403, 200]],
    [User::class, 'viewAny', [403, 403, 200]],
    [User::class, 'create', [403, 403, 200]],
]);

it('answers over HTTP the same way for a hidden and a missing record', function (): void {
    Route::middleware([SubstituteBindings::class, 'can:approve,quote'])
        ->post('/_test/quotes/{quote}/approve', fn (Quote $quote): string => 'approved');
    $quote = Quote::factory()->submitted()->create();
    $buyer = User::factory()->for($quote->company)->create();

    $this->actingAs($buyer)->postJson("/_test/quotes/{$quote->id}/approve")->assertForbidden();
    $this->actingAs(User::factory()->create())->postJson("/_test/quotes/{$quote->id}/approve")->assertNotFound();
    $this->actingAs($buyer)->postJson('/_test/quotes/999999/approve')->assertNotFound();
});
