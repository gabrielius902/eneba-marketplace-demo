<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::connection()->getConfig('host'))->toBe('127.0.0.1')
        ->and(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');
});

it('supplies local artwork and publicly available offers', function () {
    DB::enableQueryLog();
    $data = $this->getJson('/api/home')->assertOk()->json();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($count)->toBeBetween(1, 10)
        ->and($data['products'])->toHaveCount(48)
        ->and(array_unique(array_column($data['products'], 'id')))->toHaveCount(48)
        ->and($data['banners'])->not->toBeEmpty();

    foreach ($data['products'] as $game) {
        expect(public_path($game['cover']))->toBeFile();
        if ($game['offers'] === []) {
            expect($game['price'])->toBeNull()->and($game['original'])->toBeNull();

            continue;
        }

        expect($game['price'])->toBeInt()->toBe(min(array_column($game['offers'], 'price')))
            ->and($game['offers'][0]['price'])->toBe($game['price']);
    }

    foreach ($data['banners'] as $banner) {
        expect(public_path($banner['image']))->toBeFile();
    }
});

it('keeps assigned and unassigned key codes out of the public response', function () {
    $body = $this->getJson('/api/home')->assertOk()->getContent();
    $codes = DB::table('digital_keys')->pluck('code');

    expect($codes)->not->toBeEmpty()
        ->and($codes->contains(fn ($code) => str_contains($body, $code)))->toBeFalse();
});

it('follows changes to seller prices, activity and inventory', function () {
    $game = collect($this->getJson('/api/home')->assertOk()->json('products'))
        ->first(fn ($game) => count($game['offers']) >= 2);
    $id = $game['id'];
    $offer = $game['offers'][1]['id'];
    $currentGame = fn () => collect($this->getJson('/api/home')->assertOk()->json('products'))
        ->firstWhere('id', $id);

    DB::table('offers')->where('id', $offer)->update(['price' => 1]);
    $updated = $currentGame();
    expect($updated['price'])->toBe(1)->and($updated['offers'][0]['id'])->toBe($offer);

    DB::table('offers')->where('id', $offer)->update(['active' => false]);
    expect($currentGame()['price'])->toBe($game['price']);

    DB::table('digital_keys')->whereNull('order_item_id')
        ->whereIn('offer_id', DB::table('offers')->select('id')->where('product_id', $id))->delete();
    $home = $this->getJson('/api/home')->assertOk()->json();
    $soldOut = collect($home['products'])->firstWhere('id', $id);
    expect($soldOut['offers'])->toBe([])->and($soldOut['price'])->toBeNull();
    foreach (['recommended', 'deals'] as $type) {
        expect(collect($home['blocks'])->firstWhere('type', $type)['productIds'])->not->toContain($id);
    }
});

it('reads banner copy, homepage order and visibility from the database', function () {
    $banner = DB::table('banners')->where('enabled', true)->orderBy('position')->first();
    DB::table('banners')->where('id', $banner->id)->update(['label' => 'New campaign']);
    DB::table('homepage_blocks')->where('type', 'deals')->update(['enabled' => false]);
    DB::table('homepage_blocks')->where('type', 'recommended')->update(['position' => 99, 'heading' => 'Just for you']);

    $home = $this->getJson('/api/home')->assertOk()->json();
    expect($home['banners'][0]['label'])->toBe('New campaign')
        ->and(array_column($home['blocks'], 'type'))->not->toContain('deals')
        ->and(collect($home['blocks'])->last()['heading'])->toBe('Just for you');
});

it('does not advertise a disabled category or a disabled banner', function () {
    $category = DB::table('categories')->where('name', 'Winter Sale')->first();
    DB::table('categories')->where('id', $category->id)->update(['enabled' => false]);
    DB::table('banners')->where('label', 'Warbound')->update(['enabled' => false]);

    $data = $this->getJson('/api/home')->assertOk()->json();
    expect($data['categories'])->not->toContain($category->name)
        ->and(array_column($data['banners'], 'label'))->not->toContain('Winter Sale', 'Warbound')
        ->and(array_column($data['banners'], 'label'))->toContain('Gift Quest');
});

it('ranks best sellers by completed units and ignores cancelled orders', function () {
    $ranking = function () {
        $blocks = $this->getJson('/api/home')->assertOk()->json('blocks');

        return collect($blocks)->firstWhere('type', 'best_sellers')['productIds'];
    };
    $item = DB::table('order_items')->orderBy('quantity')->first();
    $id = DB::table('offers')->where('id', $item->offer_id)->value('product_id');
    expect($ranking()[0])->not->toBe($id);

    DB::table('order_items')->where('id', $item->id)->update(['quantity' => 100]);
    expect($ranking()[0])->toBe($id);

    DB::table('orders')->where('id', $item->order_id)->update(['status' => 'cancelled']);
    expect($ranking())->not->toContain($id);
});

it('seeds repeatedly without replacing sales, assigned stock or order snapshots', function () {
    $tables = ['products', 'offers', 'sellers', 'orders', 'order_items', 'digital_keys', 'homepage_blocks', 'categories', 'banners'];
    $counts = fn () => array_map(fn ($table) => DB::table($table)->count(), $tables);
    $assigned = fn () => DB::table('digital_keys')->whereNotNull('order_item_id')
        ->orderBy('id')->pluck('order_item_id', 'id')->all();
    $sold = $assigned();
    $item = DB::table('order_items')->first();
    DB::table('offers')->where('id', $item->offer_id)->update(['price' => 1]);
    DB::table('digital_keys')->where('offer_id', $item->offer_id)->whereNull('order_item_id')->delete();
    $before = $counts();

    $this->seed();
    expect($counts())->toBe($before)
        ->and($sold)->not->toBeEmpty()
        ->and($assigned())->toBe($sold)
        ->and(DB::table('offers')->where('id', $item->offer_id)->value('price'))->toBe(1)
        ->and(DB::table('order_items')->where('id', $item->id)->first())->toEqual($item);
});

it('allows different buyers to share a checkout token but rejects a duplicate per buyer', function () {
    [$first, $second] = User::factory()->count(2)->create();
    $order = ['token' => 'retry', 'fingerprint' => 'sample', 'status' => 'completed', 'total' => 100];
    $insert = fn (User $buyer) => DB::table('orders')->insert(['user_id' => $buyer->id] + $order);

    expect($insert($first))->toBeTrue()
        ->and($insert($second))->toBeTrue();
    expect(fn () => $insert($first))->toThrow(UniqueConstraintViolationException::class);
});

it('enforces catalog constraints in PostgreSQL', function (string $sql, string $state) {
    expect(fn () => DB::statement($sql))->toThrow(function (QueryException $error) use ($state) {
        expect($error->errorInfo[0])->toBe($state);
    });
})->with([
    'zero price' => ['UPDATE offers SET price = 0', '23514'],
    'invalid discount' => ['UPDATE offers SET original = price - 1', '23514'],
    'duplicate seller per product' => ['INSERT INTO offers (product_id, seller_id, price, active) SELECT product_id, seller_id, price, active FROM offers LIMIT 1', '23505'],
    'duplicate product slug' => ["UPDATE products SET slug = 'same-slug'", '23505'],
    'missing banner destination' => ['UPDATE banners SET category_id = NULL, product_id = NULL', '23514'],
    'key linked to another offer' => ['UPDATE digital_keys SET order_item_id = (SELECT min(id) FROM order_items)', '23503'],
]);
