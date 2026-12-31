<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('marketplace:initialize', function () {
    // Serialize overlapping cold starts on the same direct PostgreSQL connection.
    DB::transaction(function () {
        DB::selectOne('SELECT pg_advisory_xact_lock(57401329)');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        if ($this->call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Migration failed.');
        }
        if (! DB::table('products')->exists() && $this->call('db:seed', ['--force' => true]) !== 0) {
            throw new RuntimeException('Initial seed failed.');
        }
    });
})->purpose('Apply migrations and seed an empty marketplace on PostgreSQL');
