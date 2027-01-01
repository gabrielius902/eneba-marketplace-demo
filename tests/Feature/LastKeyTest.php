<?php

use App\Actions\CompleteCheckout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

it('serializes competing purchases for :dataset', function (bool $sameBuyer) {
    expect(DB::connection()->getConfig('host'))->toBe('127.0.0.1')
        ->and(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');

    // Committed fixtures must be visible to the second PHP process.
    [$buyers, $seller, $offer] = DB::transaction(function () use ($sameBuyer) {
        $buyers = User::factory()->count(2)->create()->modelKeys();
        $seller = DB::table('sellers')->insertGetId(['name' => 'Race '.Str::uuid()]);
        $offer = DB::table('offers')->insertGetId([
            'seller_id' => $seller, 'product_id' => DB::table('products')->min('id'), 'price' => 100,
        ]);
        // Leave a third key in stock so only the buyer allowance can stop the second session.
        foreach (range(1, $sameBuyer ? 3 : 1) as $unit) {
            DB::table('digital_keys')->insert(['offer_id' => $offer, 'code' => 'DEMO-'.Str::uuid()]);
        }

        return [$buyers, $seller, $offer];
    });

    $quantity = $sameBuyer ? 2 : 1;
    $worker = new Process([PHP_BINARY, base_path('tests/Support/checkout-worker.php'), (string) $buyers[$sameBuyer ? 0 : 1], (string) $offer],
        base_path(), ['APP_ENV' => 'testing', 'DB_HOST' => '127.0.0.1', 'DB_DATABASE' => 'eneba_test', 'DB_URL' => '']);
    try {
        DB::transaction(function () use ($buyers, $offer, $worker, $quantity) {
            (new CompleteCheckout)->run($buyers[0], [
                'token' => (string) Str::uuid(),
                'outcome' => 'approve',
                'items' => [['offer_id' => $offer, 'price' => 100, 'quantity' => $quantity]],
            ], [$offer => $quantity]);
            $worker->start();
            $deadline = microtime(true) + 20;
            do {
                usleep(50000);
                $blocked = DB::selectOne('SELECT EXISTS (
                    SELECT 1 FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid))
                ) AS waiting')->waiting;
            } while (! $blocked && $worker->isRunning() && microtime(true) < $deadline);
            expect($blocked)->toBeTrue();
        });
        expect($worker->wait())->toBe(0);
        expect(trim($worker->getOutput()))->toBe($sameBuyer ? '422 Purchase limit' : '409 Insufficient stock.');
        expect(DB::table('orders')->whereIn('user_id', $buyers)->count())->toBe(1);
        expect(DB::table('digital_keys')->where('offer_id', $offer)->whereNotNull('order_item_id')->count())->toBe($quantity);
    } finally {
        $worker->stop();
        DB::transaction(function () use ($buyers, $seller, $offer) {
            DB::table('digital_keys')->where('offer_id', $offer)->delete();
            DB::table('order_items')->where('offer_id', $offer)->delete();
            DB::table('orders')->whereIn('user_id', $buyers)->delete();
            DB::table('offers')->where('id', $offer)->delete();
            DB::table('sellers')->where('id', $seller)->delete();
            DB::table('users')->whereIn('id', $buyers)->delete();
        });
    }
})->with(['two buyers and the last available key' => false, 'one buyer in two sessions' => true]);
