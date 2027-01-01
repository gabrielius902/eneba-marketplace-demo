<?php

use App\Actions\CompleteCheckout;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::connection()->getConfig('host') !== '127.0.0.1'
    || DB::selectOne('SELECT current_database() AS name')->name !== 'eneba_test') {
    exit(2);
}

$offer = (int) $argv[2];
try {
    (new CompleteCheckout)->run((int) $argv[1], [
        'token' => (string) Str::uuid(),
        'outcome' => 'approve',
        'items' => [['offer_id' => $offer, 'price' => 100, 'quantity' => 1]],
    ], [$offer => 1]);
    echo 'created';
} catch (ValidationException $error) {
    echo isset($error->errors()['items']) ? '422 Purchase limit' : 'Unexpected validation error';
} catch (HttpException $error) {
    echo $error->getStatusCode().' '.$error->getMessage();
}
