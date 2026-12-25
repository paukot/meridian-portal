<?php

declare(strict_types=1);

use App\Models\Invoice;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->invoice = Invoice::factory()->issued()->create();
    $this->other = Invoice::factory()->overdue()->create();
});

it('lists the invoices of the user, all of them for finance admins', function (string $role): void {
    $user = match ($role) {
        'buyer' => User::factory()->for($this->invoice->company)->create(),
        'vendor' => User::factory()->vendorManager($this->invoice->vendor)->create(),
        default => User::factory()->financeAdmin()->create(),
    };

    $this->actingAs($user)->get('/invoices')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Invoices/Index')
        ->has('invoices.data', $role === 'admin' ? 2 : 1)
        ->where('invoices.data', fn ($rows): bool => collect($rows)->contains('id', $this->invoice->id)));
})->with(['buyer', 'vendor', 'admin']);

it('filters by status and by invoice or order number', function (string $query): void {
    $query = strtr($query, ['{invoice}' => mb_strtolower($this->other->invoice_number), '{order}' => $this->other->order->number]);

    $this->actingAs(User::factory()->financeAdmin()->create())
        ->get("/invoices?{$query}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $this->other->id));
})->with(['status=overdue', 'search={invoice}', 'search={order}']);

it('rejects an unknown status', function (): void {
    $this->actingAs(User::factory()->create())->getJson('/invoices?status=lost')->assertJsonValidationErrorFor('status');
});

it('shows an invoice and offers changes only to those who may make them', function (): void {
    $this->actingAs(User::factory()->for($this->invoice->company)->create())
        ->get("/invoices/{$this->invoice->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Invoices/Show')
            ->where('invoice.invoice_number', $this->invoice->invoice_number)
            ->where('invoice.has_pdf', true)
            ->where('can', ['markPaid' => false, 'void' => false]));

    $this->actingAs(User::factory()->vendorManager($this->invoice->vendor)->create())
        ->get("/invoices/{$this->invoice->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('can', ['markPaid' => true, 'void' => true]));

    $this->actingAs(User::factory()->create())->get("/invoices/{$this->invoice->id}")->assertNotFound();
});
