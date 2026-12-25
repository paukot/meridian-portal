<?php

declare(strict_types=1);

use App\Services\PortalResetter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Sleep;

// Uses the real Redis server under its own prefix, because the point is which keys survive.
beforeEach(function (): void {
    $this->prefix = 'pest-reset-'.getmypid().'-';
    config([
        'database.redis.options.prefix' => "{$this->prefix}app-",
        'cache.default' => 'redis',
        'queue.default' => 'redis',
    ]);
    $this->app->forgetInstance('redis');
    Redis::clearResolvedInstance('redis');
    Sleep::fake();
});

afterEach(function (): void {
    foreach (['default', 'cache'] as $name) {
        $client = Redis::connection($name)->client();
        $client->setOption(\Redis::OPT_PREFIX, '');
        $keys = $client->keys("{$this->prefix}*");

        if ($keys !== []) {
            $client->del($keys);
        }
    }
});

it('deletes the cache, sessions and queued jobs of this application only', function (): void {
    $cachePrefix = Cache::getStore()->getPrefix();
    Cache::put('kept-nowhere', 1, 60);
    Cache::lock('idempotency:1:key', 60)->get();
    Cache::lock(PortalResetter::LOCK, 60)->get();
    Redis::connection()->set("{$cachePrefix}session-id", 'session');
    Redis::connection()->rpush('queues:invoices', ['stale job']);
    Redis::connection()->zadd('queues:imports:delayed', 1, 'stale job');

    $client = Redis::connection('cache')->client();
    $client->setOption(\Redis::OPT_PREFIX, '');
    $client->set("{$this->prefix}other-app-cache", 'theirs');
    $client->setOption(\Redis::OPT_PREFIX, "{$this->prefix}app-");

    app(PortalResetter::class)->reset();

    expect(Cache::get('kept-nowhere'))->toBeNull()
        ->and(Redis::connection()->exists("{$cachePrefix}session-id"))->toBe(0)
        ->and(Cache::lock('idempotency:1:key', 1)->get())->toBeTrue()
        ->and(Cache::lock(PortalResetter::LOCK, 1)->get())->toBeFalse()
        ->and(Queue::size('invoices') + Queue::size('imports'))->toBe(0);

    $client->setOption(\Redis::OPT_PREFIX, '');
    expect($client->get("{$this->prefix}other-app-cache"))->toBe('theirs');
});

it('waits for running jobs, but not forever', function (): void {
    Redis::connection()->zadd('queues:invoices:reserved', now()->addMinute()->timestamp, 'running job');
    Sleep::whenFakingSleep(function (): void {
        Redis::connection()->del('queues:invoices:reserved');
    });

    app(PortalResetter::class)->reset();
    Sleep::assertSleptTimes(1);

    Redis::connection()->zadd('queues:invoices:reserved', now()->addMinute()->timestamp, 'crashed job');
    Sleep::fake();
    Sleep::whenFakingSleep(fn () => $this->travel(1)->seconds());

    app(PortalResetter::class)->reset();
    expect(Queue::reservedSize('invoices'))->toBe(0);
});
