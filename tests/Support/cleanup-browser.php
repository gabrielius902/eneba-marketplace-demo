<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$email = $argv[1] ?? '';
if (! $app->environment('testing')
    || DB::connection()->getConfig('host') !== '127.0.0.1'
    || DB::selectOne('SELECT current_database() AS name')->name !== 'eneba_test'
    || ! preg_match('/^demo-[a-f0-9-]{36}@example\.test$/D', $email)) {
    throw new RuntimeException('Expected an isolated browser test buyer and database.');
}

DB::transaction(function () use ($email) {
    $buyer = DB::table('users')->where('email', $email)->where('name', 'Browser test buyer')->lockForUpdate()->first(['id']);
    if (! $buyer) {
        return;
    }

    $orders = DB::table('orders')->where('user_id', $buyer->id)->pluck('id');
    $items = DB::table('order_items')->whereIn('order_id', $orders)->pluck('id');
    DB::table('digital_keys')->whereIn('order_item_id', $items)->update(['order_item_id' => null]);
    DB::table('order_items')->whereIn('id', $items)->delete();
    DB::table('orders')->whereIn('id', $orders)->delete();
    DB::table('sessions')->where('user_id', $buyer->id)->delete();
    DB::table('users')->where('id', $buyer->id)->delete();
});
