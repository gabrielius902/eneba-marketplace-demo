<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');
    $this->buyer = User::factory()->create();
    $this->offer = DB::table('offers as o')->join('products as p', 'p.id', '=', 'o.product_id')
        ->where('p.slug', 'ashen-crown-standard-steam-global')->where('o.price', 2249)->value('o.id');
    $this->payload = [
        'token' => (string) Str::uuid(),
        'outcome' => 'approve',
        'items' => [['offer_id' => $this->offer, 'price' => 2249, 'quantity' => 2]],
    ];
});

it('delivers once and scopes purchased keys to their buyer', function () {
    $this->actingAs($this->buyer)->withSession(['cart' => [$this->offer => 2]]);
    $id = $this->postJson('/api/checkout', $this->payload)->assertCreated()->assertSessionMissing('cart')->json('id');
    $url = '/api/orders/'.$id;
    $order = $this->getJson($url)->assertOk()->assertJsonPath('total', 4498)
        ->assertJsonPath('items.0.seller_name', 'Arcade Shop')->assertJsonCount(2, 'items.0.keys');
    expect($order->headers->hasCacheControlDirective('no-store'))->toBeTrue();
    $keys = $order->json('items.0.keys');
    expect(array_unique($keys))->toHaveCount(2);
    $this->postJson('/api/checkout', $this->payload)->assertOk()->assertJsonPath('id', $id);
    $this->withSession(['cart' => [$this->offer => 1]]);
    $this->postJson('/api/checkout', $this->payload)->assertOk()->assertSessionHas('cart', [$this->offer => 1]);
    $this->payload['items'][0]['quantity'] = 1;
    $this->postJson('/api/checkout', $this->payload)->assertConflict();
    DB::table('offers')->where('id', $this->offer)->update(['price' => 99]);
    $this->getJson($url)->assertJsonPath('items.0.price', 2249)->assertJsonPath('items.0.keys', $keys);
    $this->getJson('/api/orders')->assertJsonCount(1)->assertJsonMissingPath('0.items');
    $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
});

it('shows remaining allowance before payment and keeps blocked guest selections editable', function () {
    $cart = [$this->offer => 2];
    $this->actingAs($this->buyer)->withSession(['cart' => $cart]);
    $this->postJson('/api/checkout', $this->payload)->assertCreated();
    $this->withSession(['cart' => $cart])->getJson('/api/checkout')->assertOk()
        ->assertJsonPath('remaining', 3)->assertJsonPath('ready', false)
        ->assertJsonPath('items.0.limit', 0)->assertJsonPath('items.0.available', false)
        ->assertJsonPath('items.0.reason', fn ($message) => str_contains($message, '24-hour'))
        ->assertSessionHas('cart', $cart);
    $this->deleteJson('/api/cart/items/'.$this->offer)->assertOk()->assertJsonCount(0, 'items');
    $this->postJson('/api/cart/items', ['offer_id' => $this->offer])->assertUnprocessable();
    $this->travel(24)->hours();
    $this->postJson('/api/cart/items', ['offer_id' => $this->offer])
        ->assertOk()->assertJsonPath('remaining', 5)->assertJsonPath('ready', true);
});

it('rejects a client-selected buyer and keeps the order list scoped to the session', function () {
    $other = User::factory()->create();
    $this->actingAs($this->buyer)->withSession(['cart' => [$this->offer => 2]]);
    $this->postJson('/api/checkout', $this->payload + ['user_id' => $other->id, 'buyer_id' => $other->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'buyer_id']);
    $this->postJson('/api/checkout', $this->payload)->assertCreated();
    $this->actingAs($other)->getJson('/api/orders?user_id='.$this->buyer->id)->assertOk()->assertJsonCount(0);
});

it('applies a rolling per-offer limit without affecting another buyer or replays', function () {
    $this->travelTo(now()->startOfSecond());
    $cart = [$this->offer => 2];
    $this->actingAs($this->buyer)->withSession(['cart' => $cart]);
    $id = $this->postJson('/api/checkout', $this->payload)->assertCreated()->json('id');
    $this->postJson('/api/checkout', $this->payload)->assertOk()->assertJsonPath('id', $id);
    $next = array_replace($this->payload, ['token' => (string) Str::uuid()]);
    $next['items'][0]['quantity'] = 1;
    $this->withSession(['cart' => [$this->offer => 1]]);
    $this->postJson('/api/checkout', $next)->assertUnprocessable()
        ->assertJsonValidationErrors('items')->assertSessionHas('cart', [$this->offer => 1]);
    expect(DB::table('digital_keys')->where('offer_id', $this->offer)->whereNull('order_item_id')->count())->toBe(3);
    $this->actingAs(User::factory()->create())->postJson('/api/checkout', $next)->assertCreated();
    $this->actingAs($this->buyer)->withSession(['cart' => [$this->offer => 1]]);
    $this->travel(86399)->seconds();
    $this->postJson('/api/checkout', $next)->assertUnprocessable();
    $this->travel(1)->seconds();
    $this->postJson('/api/checkout', $next)->assertCreated();
});

it('counts units across offers and orders, with five allowed and no partial fulfillment', function () {
    $offers = DB::table('offers')->where('active', true)
        ->whereIn('id', DB::table('digital_keys')->whereNull('order_item_id')->select('offer_id'))
        ->orderBy('id')->limit(4)->get(['id', 'price']);
    $this->actingAs($this->buyer);
    $buy = function (array $quantities) use ($offers) {
        $cart = $items = [];
        foreach ($quantities as $index => $quantity) {
            $offer = $offers[$index];
            $cart[$offer->id] = $quantity;
            $items[] = ['offer_id' => $offer->id, 'quantity' => $quantity, 'price' => $offer->price];
        }

        return $this->withSession(['cart' => $cart])->postJson('/api/checkout', [
            'token' => (string) Str::uuid(), 'outcome' => 'approve', 'items' => $items,
        ]);
    };
    $buy([2, 2])->assertCreated();
    $this->withSession(['cart' => [$offers[2]->id => 1, $offers[3]->id => 1]])->getJson('/api/checkout')
        ->assertJsonPath('ready', false)->assertJsonPath('remaining', 1)
        ->assertJsonPath('notice', fn ($message) => str_contains($message, '24-hour'));
    $this->deleteJson('/api/cart/items/'.$offers[3]->id)->assertJsonPath('ready', true);
    $buy([2 => 1, 3 => 1])->assertUnprocessable()->assertJsonValidationErrors('items');
    $buy([2 => 1])->assertCreated();
    $buy([3 => 1])->assertUnprocessable();
    expect(DB::table('orders')->where('user_id', $this->buyer->id)->count())->toBe(2);
});

it('can purchase the remaining offer after a deleted offer disappears from review', function () {
    $this->actingAs($this->buyer)->withSession(['cart' => [$this->offer => 2, PHP_INT_MAX => 1]]);
    $this->getJson('/api/checkout')->assertOk()->assertJsonCount(1, 'items')
        ->assertJsonPath('ready', true)->assertSessionHas('cart', [$this->offer => 2]);
    $this->postJson('/api/checkout', $this->payload)->assertCreated();
});

it('refuses guest checkout and anonymous order access', function () {
    $this->postJson('/api/checkout', $this->payload)->assertUnauthorized();
    $this->getJson('/api/orders/1')->assertUnauthorized();
    $this->get('/orders/1')->assertRedirect('/login?next=%2Forders%2F1');
});

it('retains the cart and stock when payment is declined or review is stale', function (string $reason, int $status) {
    $cart = [$this->offer => 2];
    $this->actingAs($this->buyer)->withSession(['cart' => $cart]);
    match ($reason) {
        'decline' => $this->payload['outcome'] = 'decline',
        'price' => DB::table('offers')->where('id', $this->offer)->update(['price' => 2300]),
        'disabled' => DB::table('offers')->where('id', $this->offer)->update(['active' => false]),
        'tampered' => $this->payload['items'][0]['price'] = 1,
        'quantity' => $this->payload['items'][0]['quantity'] = 1,
        'duplicate' => $this->payload['items'][] = $this->payload['items'][0],
    };
    $this->postJson('/api/checkout', $this->payload)->assertStatus($status)->assertSessionHas('cart', $cart);
    $this->assertDatabaseMissing('orders', ['user_id' => $this->buyer->id]);
    expect(DB::table('digital_keys')->where('offer_id', $this->offer)->whereNull('order_item_id')->count())->toBe(5);
})->with([['decline', 402], ['price', 409], ['disabled', 409], ['tampered', 409], ['quantity', 409], ['duplicate', 422]]);

it('rolls back all writes if the database refuses a key assignment', function () {
    $cart = [$this->offer => 2];
    $this->actingAs($this->buyer)->withSession(['cart' => $cart]);
    // A CHECK violation logs the entire failing row, including its key. Raise a fixed error instead.
    // The test transaction rolls back both the trigger and the function.
    DB::unprepared(<<<'SQL'
        CREATE FUNCTION pg_temp.reject_assignment() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            RAISE EXCEPTION 'Test assignment rejected';
        END;
        $$;
        CREATE TRIGGER test_reject_assignment BEFORE UPDATE OF order_item_id ON digital_keys
            FOR EACH ROW EXECUTE FUNCTION pg_temp.reject_assignment();
        SQL);
    $this->postJson('/api/checkout', $this->payload)->assertServerError()->assertSessionHas('cart', $cart);
    $this->assertDatabaseMissing('orders', ['user_id' => $this->buyer->id]);
    expect(DB::table('digital_keys')->where('offer_id', $this->offer)->whereNull('order_item_id')->count())->toBe(5);
});
