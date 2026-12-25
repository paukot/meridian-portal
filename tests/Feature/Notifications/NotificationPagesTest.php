<?php

declare(strict_types=1);

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    [$this->user, $this->other] = User::factory()->count(2)->create()->all();
    $invoice = Invoice::factory()->issued()->create();

    foreach ([$this->user, $this->user, $this->other] as $recipient) {
        $recipient->notify(new InvoiceIssuedNotification($invoice));
    }
});

it('shows users only their own notifications and unread count', function (): void {
    $this->actingAs($this->user)->get('/notifications')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Notifications/Index')
        ->has('entries.data', 2)
        ->has('entries.data.0', fn (AssertableInertia $entry) => $entry
            ->where('event', 'invoice.issued')
            ->where('read_at', null)
            ->hasAll(['id', 'title', 'body', 'entity_type', 'entity_id', 'action_url', 'download_url', 'created_at']))
        ->where('notifications.unreadCount', 2)
        ->missing('latestNotifications')
        ->reloadOnly('latestNotifications', fn (AssertableInertia $reload) => $reload->has('latestNotifications', 2)));
});

it('marks one notification as read', function (): void {
    $id = $this->user->notifications()->firstOrFail()->id;

    $this->actingAs($this->user)->post("/notifications/{$id}/read")->assertStatus(303);

    expect($this->user->unreadNotifications()->count())->toBe(1);
});

it('does not reach the notifications of someone else', function (): void {
    $id = $this->other->notifications()->sole()->id;

    $this->actingAs($this->user)->post("/notifications/{$id}/read")->assertNotFound();
    $this->actingAs($this->user)->post('/notifications/not-a-uuid/read')->assertNotFound();
    $this->actingAs($this->user)->post('/notifications/read-all')->assertStatus(303);

    expect($this->user->unreadNotifications()->count())->toBe(0)
        ->and($this->other->unreadNotifications()->count())->toBe(1);
});
