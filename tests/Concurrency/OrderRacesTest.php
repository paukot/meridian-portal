<?php

declare(strict_types=1);

use App\Actions\Orders\ConfirmOrderAction;
use App\Actions\Orders\ConvertQuoteToOrderAction;
use App\Actions\Orders\PlaceDirectOrderAction;
use App\Data\RequestedLinesData;
use App\Exceptions\CreditLimitExceededException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

/**
 * Run each attempt in its own process and database connection. The products stay locked until
 * every attempt, started in the given order, waits for a lock, so they always overlap.
 *
 * @param  list<int>  $lockedProductIds
 * @return list<string> 'ok' or the class of the exception, per attempt.
 */
function race(array $lockedProductIds, Closure ...$attempts): array
{
    $directory = sys_get_temp_dir().'/race-'.bin2hex(random_bytes(6));
    mkdir($directory);
    $waitFor = function (Closure $condition): void {
        $deadline = microtime(true) + 10;

        while (! $condition() && microtime(true) < $deadline) {
            usleep(5_000);
        }
    };

    // Processes must not share a connection, so close it before forking.
    DB::purge();
    $children = [];

    foreach (array_values($attempts) as $index => $attempt) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            $waitFor(fn (): bool => file_exists("{$directory}/start-{$index}"));

            try {
                $attempt();
                $result = 'ok';
            } catch (Throwable $exception) {
                $result = $exception::class;
            }

            file_put_contents("{$directory}/result-{$index}", $result);
            // Skip the shutdown of the test runner, which belongs to the parent.
            posix_kill((int) getmypid(), SIGKILL);
        }

        $children[$index] = $pid;
    }

    $everyoneWaited = true;

    DB::transaction(function () use ($lockedProductIds, $children, $directory, $waitFor, &$everyoneWaited): void {
        Product::query()->lockedForStock($lockedProductIds)->get();
        $countWaiting = function (): int {
            DB::select('select pg_stat_clear_snapshot()');

            return (int) DB::table('pg_stat_activity')
                ->whereRaw('datname = current_database()')
                ->where('wait_event_type', 'Lock')
                ->count();
        };

        foreach (array_keys($children) as $index) {
            touch("{$directory}/start-{$index}");
            $waitFor(fn (): bool => $countWaiting() > $index);
            $everyoneWaited = $everyoneWaited && $countWaiting() > $index;
        }
    });

    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
    }

    $results = array_map(
        fn (int $index): string => (string) @file_get_contents("{$directory}/result-{$index}"),
        array_keys($children),
    );
    array_map(unlink(...), glob("{$directory}/*") ?: []);
    rmdir($directory);

    expect($everyoneWaited)->toBeTrue('An attempt finished before the others started.');

    return $results;
}

beforeEach(function (): void {
    $this->vendor = Vendor::factory()->create();
    [$this->first, $this->second] = Product::factory()->count(2)->for($this->vendor)->create(['stock_on_hand' => 5, 'base_price_cents' => 1_000]);
    $this->buyer = fn (int $creditLimit = 0): User => User::factory()
        ->for(Company::factory()->create(['credit_limit_cents' => $creditLimit]))
        ->create();
    $this->place = fn (User $buyer, array $quantities, string $key): Closure => fn () => app(PlaceDirectOrderAction::class)
        ->execute($buyer, Company::query()->findOrFail($buyer->company_id), $this->vendor, new RequestedLinesData($quantities, null), $key);
});

it('never sells the same units twice', function (): void {
    $results = race(
        [$this->first->id],
        ($this->place)(($this->buyer)(), [$this->first->id => 4], 'a'),
        ($this->place)(($this->buyer)(), [$this->first->id => 4], 'b'),
    );

    expect($results)->toEqualCanonicalizing(['ok', InsufficientStockException::class])
        ->and(Order::query()->count())->toBe(1)
        ->and($this->first->heldQuantity())->toBe(4);
});

it('does not deadlock on orders that list the same products in opposite order', function (): void {
    $results = race(
        [$this->second->id],
        ($this->place)(($this->buyer)(), [$this->second->id => 2, $this->first->id => 2], 'a'),
        ($this->place)(($this->buyer)(), [$this->first->id => 2, $this->second->id => 2], 'b'),
    );

    expect($results)->toBe(['ok', 'ok']);
});

it('does not let two orders use the same credit', function (): void {
    $buyer = ($this->buyer)(2_000);

    $results = race(
        [$this->first->id, $this->second->id],
        ($this->place)($buyer, [$this->first->id => 1], 'a'),
        ($this->place)($buyer, [$this->second->id => 1], 'b'),
    );

    expect($results)->toBe(['ok', CreditLimitExceededException::class]);
});

it('places one order when the same request runs twice at once', function (): void {
    $buyer = ($this->buyer)();
    $attempt = ($this->place)($buyer, [$this->first->id => 1], 'same');

    expect(race([$this->first->id], $attempt, $attempt))->toBe(['ok', 'ok'])
        ->and(Order::query()->count())->toBe(1);
});

it('does not deadlock when a vendor confirms while the company checks out', function (): void {
    $buyer = ($this->buyer)();
    $manager = User::factory()->vendorManager($this->vendor)->create();
    $order = ($this->place)($buyer, [$this->first->id => 1], 'a')();

    $results = race(
        [$this->first->id],
        fn () => app(ConfirmOrderAction::class)->execute($manager, $order),
        ($this->place)($buyer, [$this->first->id => 1], 'b'),
    );

    expect($results)->toBe(['ok', 'ok'])
        ->and(Invoice::query()->count())->toBe(1);
});

it('converts a quote once when two colleagues click at the same time', function (): void {
    $buyer = ($this->buyer)();
    $quote = Quote::factory()->for($buyer->company)->for($this->vendor)->approved()->create();
    QuoteItem::factory()->for($quote)->for($this->first)->create();
    $convert = fn (string $key): Closure => fn () => app(ConvertQuoteToOrderAction::class)->execute($buyer, $quote, $key);

    expect(race([$this->first->id], $convert('a'), $convert('b')))->toBe(['ok', InvalidStateTransitionException::class])
        ->and(Order::query()->count())->toBe(1);
});
