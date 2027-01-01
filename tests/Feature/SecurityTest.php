<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

uses(DatabaseTransactions::class);

beforeEach(function () {
    expect(DB::connection()->getConfig('host'))->toBe('127.0.0.1')
        ->and(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');
});

it('protects the browser shell and keeps authenticated responses out of caches', function () {
    $this->withoutVite()->actingAs(User::factory()->create());
    foreach (['/orders', '/checkout', '/api/me', '/api/orders'] as $url) {
        $response = $this->get($url)->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'same-origin')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($response->headers->hasCacheControlDirective('no-store'))->toBeTrue()
            ->and($response->headers->get('Content-Security-Policy'))
            ->toContain("frame-ancestors 'none'")->not->toContain('unsafe-inline');
    }
});

it('hashes submitted passwords as literal text even if they look like stored hashes', function () {
    $password = Hash::make(bin2hex(random_bytes(16)));
    $login = $this->postJson('/api/register', [
        'name' => 'Buyer',
        'password' => $password, 'password_confirmation' => $password,
    ])->assertCreated()->json('email');
    expect(Hash::check($password, User::whereEmail($login)->firstOrFail()->password))->toBeTrue();
});

it('returns validation errors for passwords that bcrypt cannot store', function () {
    $password = "example\0example";
    foreach (['register', 'login'] as $route) {
        $this->postJson('/api/'.$route, [
            'name' => 'Buyer', 'email' => 'buyer@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
});

it('rejects supplied identities consistently and never grants account attributes from registration', function () {
    $known = User::factory()->create();
    $password = bin2hex(random_bytes(16));
    $data = ['name' => 'Buyer', 'password' => $password, 'password_confirmation' => $password];
    $first = $this->postJson('/api/register', $data + ['email' => $known->email])->assertUnprocessable();
    $this->postJson('/api/register', $data + ['email' => 'unused@example.test'])
        ->assertUnprocessable()->assertExactJson($first->json());
    $fields = ['id' => $known->id, 'role' => 'admin', 'is_admin' => true, 'email_verified_at' => now()];
    $this->postJson('/api/register', $data + $fields)->assertUnprocessable()->assertJsonValidationErrors(array_keys($fields));
    $this->postJson('/api/register', array_replace($data, ['name' => 'unused@example.test']))
        ->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->assertGuest();
});

it('limits checkout attempts separately for each buyer', function () {
    $this->actingAs(User::factory()->create());
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/checkout')->assertUnprocessable();
    }
    $this->postJson('/api/checkout')->assertTooManyRequests();
    $this->actingAs(User::factory()->create())->postJson('/api/checkout')->assertUnprocessable();
});

it('reports database failures without logging statements, values or exception text', function () {
    Log::spy();
    report(new QueryException('pgsql', 'select ?', ['private value'], new PDOException('private row', 12345)));
    Log::shouldHaveReceived('error')->once()->with('Database operation failed.', [
        'exception_type' => QueryException::class, 'sqlstate' => 12345,
    ]);
    Log::shouldHaveReceived('error')->once();
});
