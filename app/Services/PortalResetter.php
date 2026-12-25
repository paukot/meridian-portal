<?php

declare(strict_types=1);

namespace App\Services;

use Database\Seeders\BasePortalSeeder;
use Illuminate\Cache\RedisStore;
use Illuminate\Queue\RedisQueue;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use LogicException;

/**
 * Wipes all portal data and seeds the fixed accounts and catalog again. Callers must make sure this
 * is allowed: only the testing API (ADR-008) and the demo commands (ADR-013) use it.
 */
class PortalResetter
{
    /**
     * Held by the demo commands while they run, so the reset must not delete it.
     */
    public const string LOCK = 'meridian:demo-reset';

    private const int MAX_WAIT_SECONDS = 15;

    public function reset(): void
    {
        $this->stopQueuedWork();

        DB::transaction(function (): void {
            $this->emptyDatabase();
            Artisan::call('db:seed', ['--class' => BasePortalSeeder::class, '--force' => true]);
        }, attempts: 3);

        Storage::disk('local')->deleteDirectory('invoices');
        Storage::disk('local')->deleteDirectory('bulk-imports');

        $this->clearCacheAndSessions();
    }

    /**
     * Drop waiting jobs and let running ones finish. IDs start at 1 again, so a job left over from
     * before could otherwise change a new record that has the same ID.
     */
    private function stopQueuedWork(): void
    {
        $connection = Queue::connection();

        if (! $connection instanceof RedisQueue) {
            return;
        }

        $queues = config()->array('horizon.defaults.supervisor-1.queue');
        $deadline = now()->addSeconds(self::MAX_WAIT_SECONDS);

        do {
            foreach ($queues as $queue) {
                $connection->getConnection()->command('del', [["queues:{$queue}", "queues:{$queue}:delayed", "queues:{$queue}:notify"]]);
            }

            $isBusy = array_any($queues, fn (string $queue): bool => $connection->reservedSize($queue) > 0);

            if ($isBusy) {
                Sleep::for(100)->milliseconds();
            }
        } while ($isBusy && now()->isBefore($deadline));

        foreach ($queues as $queue) {
            $connection->clear($queue);
        }
    }

    /**
     * Document numbers come from standalone sequences, which TRUNCATE leaves alone.
     */
    private function emptyDatabase(): void
    {
        $grammar = DB::getQueryGrammar();
        $tables = array_diff(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), ['migrations']);
        DB::statement('TRUNCATE '.implode(', ', array_map($grammar->wrapTable(...), $tables)).' CASCADE');

        foreach (DB::table('pg_sequences')->whereRaw('schemaname = current_schema()')->where('sequencename', '!=', 'migrations_id_seq')->pluck('sequencename') as $sequence) {
            DB::statement("ALTER SEQUENCE {$grammar->wrap($sequence)} RESTART");
        }
    }

    /**
     * Sessions go too: user IDs are handed out again, so an old session could belong to someone else.
     *
     * Only deletes keys of this application, because other projects can share a local Redis server.
     */
    private function clearCacheAndSessions(): void
    {
        $store = Cache::getStore();

        if (! $store instanceof RedisStore) {
            Cache::flush();

            return;
        }

        $kept = $store->getPrefix().self::LOCK;

        foreach ([$store->connection(), $store->lockConnection(), Redis::connection(config('session.connection'))] as $connection) {
            $this->deleteKeys($connection, $store->getPrefix(), $kept);
        }
    }

    /**
     * SCAN matches and returns full key names, while DEL adds the connection prefix itself.
     */
    private function deleteKeys(Connection $connection, string $prefix, string $kept): void
    {
        if (! $connection instanceof PhpRedisConnection) {
            throw new LogicException('Resetting the portal needs the phpredis client.');
        }

        $connectionPrefix = config()->string('database.redis.options.prefix');
        $cursor = null;

        do {
            $result = $connection->scan($cursor, ['match' => "{$connectionPrefix}{$prefix}*", 'count' => 1000]);

            if (! is_array($result)) {
                return;
            }

            [$cursor, $fullKeys] = $result;
            $keys = array_diff(
                array_map(fn (string $key): string => substr($key, strlen($connectionPrefix)), $fullKeys),
                [$kept],
            );

            if ($keys !== []) {
                $connection->command('del', [array_values($keys)]);
            }
        } while ((string) $cursor !== '0');
    }
}
