<?php

use Illuminate\Support\Facades\DB;

it('connects to the isolated PostgreSQL database', function () {
    expect(DB::selectOne('SELECT current_database() AS name')->name)->toBe('eneba_test');
    $this->get('/api/health')->assertOk()->assertExactJson(['status' => 'ok']);
});

it('hides connection errors', function () {
    DB::shouldReceive('selectOne')->andThrow(new PDOException('private details'));
    $this->get('/api/health')->assertStatus(503)->assertExactJson(['status' => 'unavailable']);
});

it('keeps missing API routes out of the frontend', function () {
    $this->get('/api/missing')->assertNotFound()->assertJsonStructure(['message']);
});

it('serves React on a direct visit', function () {
    $this->withoutVite()->get('/system/status')->assertOk()->assertViewIs('app');
});
