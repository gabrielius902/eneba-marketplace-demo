<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');
    $this->offer = DB::table('offers as o')->join('products as p', 'p.id', '=', 'o.product_id')
        ->where('p.slug', 'ashen-crown-standard-steam-global')->where('o.price', 2249)->value('o.id');
    $this->credentials = ['email' => 'player@example.test', 'password' => bin2hex(random_bytes(16))];
});

it('preserves the seller selection during registration and clears it on logout', function () {
    $this->postJson('/api/cart/items', ['offer_id' => $this->offer, 'price' => 1])
        ->assertOk()->assertJsonPath('total', 2249);
    $session = session()->getId();
    $login = $this->postJson('/api/register', [
        'password' => $this->credentials['password'],
        'name' => 'Player', 'password_confirmation' => $this->credentials['password'],
    ])->assertCreated()->assertJsonMissingPath('password')->json('email');
    expect($login)->toMatch('/^demo-[a-f0-9-]{36}@example\.test$/');
    expect(session()->getId())->not->toBe($session);
    expect(Hash::check($this->credentials['password'], User::whereEmail($login)->first()->password))->toBeTrue();
    $this->getJson('/api/me')->assertOk()->assertJsonPath('name', 'Player');
    $this->getJson('/api/checkout')->assertOk()->assertJsonPath('items.0.seller', 'Arcade Shop');
    $this->postJson('/api/logout')->assertOk();
    $this->assertGuest('web');
    $this->getJson('/api/cart')->assertJsonPath('items', []);
});

it('rejects invalid registration, custom login addresses and invalid credentials', function () {
    User::factory()->create($this->credentials);
    $this->postJson('/api/register', ['email' => 'PLAYER@example.test', 'password' => 'bad'])
        ->assertUnprocessable()->assertJsonValidationErrors(['email', 'name', 'password']);
    $this->postJson('/api/login', ['email' => $this->credentials['email'], 'password' => 'incorrect'])
        ->assertUnprocessable();
    $this->assertGuest();
    $this->postJson('/api/cart/items', ['offer_id' => $this->offer])->assertOk();
    $this->postJson('/api/login', $this->credentials)->assertOk();
    $this->getJson('/api/cart')->assertJsonPath('items.0.id', $this->offer);
});

it('protects private endpoints and pages from missing or expired sessions', function () {
    foreach (['me', 'checkout', 'orders'] as $path) {
        $this->getJson('/api/'.$path)->assertUnauthorized();
    }
    $this->postJson('/api/logout')->assertUnauthorized();
    $this->get('/checkout')->assertRedirect('/login?next=%2Fcheckout');
    $this->get('/orders')->assertRedirect('/login?next=%2Forders');
});

it('lists only the signed-in buyer’s orders without internal tokens', function () {
    $buyer = User::factory()->create();
    $other = User::factory()->create();
    foreach ([$buyer, $other] as $user) {
        DB::table('orders')->insert(['user_id' => $user->id, 'status' => 'completed',
            'total' => $user->id, 'token' => 'sample', 'fingerprint' => 'sample']);
    }
    $this->actingAs($buyer)->getJson('/api/orders')->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.total', $buyer->id)->assertJsonMissingPath('0.token');
});

it('recalculates prices and validates aggregated quantities and live stock', function () {
    $item = ['offer_id' => $this->offer, 'quantity' => 1];
    $this->postJson('/api/cart/items', $item)->assertOk()->assertJsonPath('total', 2249);
    $this->postJson('/api/cart/items', $item)->assertJsonPath('items.0.quantity', 2);
    $this->postJson('/api/cart/items', $item)->assertUnprocessable();
    $url = '/api/cart/items/'.$this->offer;
    $this->patchJson($url, ['quantity' => 0])->assertUnprocessable();
    $this->patchJson($url, ['quantity' => 3])->assertUnprocessable();
    $this->patchJson($url, ['quantity' => 2])->assertJsonPath('total', 4498);
    DB::table('offers')->where('id', $this->offer)->update(['price' => 100]);
    $this->getJson('/api/cart')->assertJsonPath('total', 200);
    DB::table('offers')->where('id', $this->offer)->update(['active' => false]);
    $this->getJson('/api/cart')->assertJsonPath('ready', false)->assertJsonPath('total', 0);
    $this->deleteJson($url)->assertJsonPath('items', []);
    $this->deleteJson($url)->assertNotFound();
    $this->postJson('/api/cart/items', ['offer_id' => 99999999])->assertUnprocessable();
});

it('rejects a mutation with no CSRF token or trusted origin', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->postJson('/api/cart/items', ['offer_id' => $this->offer])->assertStatus(419);
});

it('limits repeated failed login attempts', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/login', $this->credentials)->assertUnprocessable();
    }
    $this->postJson('/api/login', $this->credentials)->assertStatus(429);
});
