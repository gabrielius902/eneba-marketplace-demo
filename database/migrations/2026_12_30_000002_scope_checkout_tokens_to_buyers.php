<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // NULLS NOT DISTINCT gives the sample orders their own shared namespace.
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_token_unique,
            ADD CONSTRAINT orders_user_token_unique UNIQUE NULLS NOT DISTINCT (user_id, token)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_user_token_unique,
            ADD CONSTRAINT orders_token_unique UNIQUE (token)');
    }
};
