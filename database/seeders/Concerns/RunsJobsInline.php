<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use Closure;
use Illuminate\Support\Facades\Queue;

trait RunsJobsInline
{
    /**
     * Run queued jobs and notifications at once, so the seeded state is complete when this returns.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    protected function withJobsInline(Closure $callback): mixed
    {
        $connection = Queue::getDefaultDriver();
        Queue::setDefaultDriver('sync');

        try {
            return $callback();
        } finally {
            Queue::setDefaultDriver($connection);
        }
    }
}
