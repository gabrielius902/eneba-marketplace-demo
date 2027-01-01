<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

uses(DatabaseTransactions::class);

it('paginates variants without duplicates and sorts available prices first', function () {
    $ids = [];
    $prices = [];
    foreach ([1, 2, 3] as $page) {
        $items = $this->getJson("/api/products?sort=price_desc&page=$page")
            ->assertOk()->assertJsonPath('total', 48)->assertJsonPath('pages', 3)
            ->assertJsonCount(16, 'products')->json('products');
        $ids = array_merge($ids, array_column($items, 'id'));
        $prices = array_merge($prices, array_column($items, 'price'));
    }
    expect(array_unique($ids))->toHaveCount(48)->and(array_pop($prices))->toBeNull();
    $sorted = $prices;
    rsort($sorted);
    expect($prices)->toBe($sorted);
});

it('combines filters against the cheapest available offer in cents', function () {
    $url = '/api/products?platform=Steam&region=Global&q=Ashen&min=2124&max=2124&discount=1';
    $this->getJson($url)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('products.0.price', 2124);
    $this->getJson('/api/products?q=Ashen&min=2249&max=2249')->assertJsonPath('total', 0);
});

it('matches partial and mistyped names', function (string $term) {
    $this->getJson('/api/products?per_page=5&q='.urlencode($term))->assertOk()
        ->assertJsonPath('products.0.slug', 'ashen-crown-standard-steam-global');
})->with(['ASHEN CROWN', 'shen cro', 'Ashn Crown', 'Ashen Crwon']);

it('ranks exact, prefix and substring matches in sequence', function () {
    foreach (['Moon', 'Moon Watch', 'Full Moon'] as $index => $name) {
        DB::table('products')->where('position', 3 - $index)->update(['title' => $name]);
    }
    $games = $this->getJson('/api/products?q=moon')->assertOk()->json('products');
    expect($games[0]['title'])->toStartWith('Moon (')
        ->and($games[1]['title'])->toStartWith('Moon Watch')
        ->and($games[2]['title'])->toStartWith('Full Moon');
});

it('returns no matches for unrelated or literal wildcard input', function (string $term) {
    $this->getJson('/api/products?q='.urlencode($term))->assertOk()->assertJsonPath('total', 0);
})->with(['%', '_', 'zzzzzzzzz']);

it('binds quoted product names as data in search and ranking', function () {
    $title = "Pilot's Choice";
    DB::table('products')->where('position', 1)->update(['title' => $title]);
    DB::enableQueryLog();
    $this->getJson('/api/products?'.http_build_query(['q' => $title]))->assertOk()
        ->assertJsonPath('products.0.title', fn ($value) => str_starts_with($value, $title));
    $queries = collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'word_similarity'));
    DB::disableQueryLog();
    expect($queries)->not->toBeEmpty();
    foreach ($queries as $query) {
        expect(strtolower($query['query']))->not->toContain(strtolower($title))
            ->and($query['bindings'])->toContain(strtolower($title));
    }
});

it('rejects invalid filters', function (string $params) {
    $this->getJson('/api/products?'.$params)->assertUnprocessable();
})->with(['page=0', 'min=-1', 'max=1&min=2', 'sort=SQL', 'per_page=49', 'q[]=bad']);

it('serves direct browser links and exposes only available public offers', function () {
    $slug = 'ashen-crown-standard-steam-global';
    $this->withoutVite()->get('/store')->assertOk()->assertViewIs('app');
    $this->get("/products/$slug")->assertOk()->assertViewIs('app');
    $game = $this->getJson("/api/products/$slug")->assertOk()
        ->assertJsonPath('offers.0.price', 2124)->assertJsonPath('offers.1.price', 2249)->json();
    expect(array_keys($game['offers'][0]))->toBe(['id', 'name', 'price']);
    DB::table('offers')->where('id', $game['offers'][0]['id'])->update(['active' => false]);
    $this->getJson("/api/products/$slug")->assertJsonPath('price', 2249)->assertJsonCount(1, 'offers');
    $this->getJson('/api/products/missing')->assertNotFound();
});
