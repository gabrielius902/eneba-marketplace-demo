<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title')->index();
            $table->string('edition');
            $table->string('platform');
            $table->string('region');
            $table->text('description');
            $table->string('cover');
            $table->date('release_date');
            $table->integer('cashback')->default(0);
            $table->integer('likes')->default(0);
            $table->integer('position')->default(0);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE products ADD CHECK (cashback BETWEEN 0 AND 100), ADD CHECK (likes >= 0)');

        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('seller_id')->index()->constrained();
            $table->boolean('active')->default(true);
            $table->integer('price');
            $table->integer('original')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'seller_id']);
        });
        DB::statement('ALTER TABLE offers ADD CHECK (price > 0), ADD CHECK (original IS NULL OR original > price)');

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('token')->unique();
            $table->string('fingerprint');
            $table->string('status');
            $table->integer('total');
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
        DB::statement('ALTER TABLE orders ADD CHECK (total > 0)');

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained();
            $table->foreignId('offer_id')->index()->constrained();
            $table->string('title');
            $table->string('seller_name');
            $table->integer('price');
            $table->integer('quantity');
            $table->timestamps();
            $table->unique(['id', 'offer_id']);
        });
        DB::statement('ALTER TABLE order_items ADD CHECK (price > 0), ADD CHECK (quantity > 0)');

        Schema::create('digital_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->index()->constrained();
            $table->string('code')->unique();
            $table->foreignId('order_item_id')->nullable()->index();
            $table->timestamps();

            // A key can only fulfill an order item for the same seller offer.
            $table->foreign(['order_item_id', 'offer_id'])->references(['id', 'offer_id'])->on('order_items');
        });
        DB::statement('CREATE INDEX digital_keys_available ON digital_keys (offer_id, id) WHERE order_item_id IS NULL');

        Schema::create('homepage_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique();
            $table->string('heading');
            $table->integer('position');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('kind');
            $table->string('value')->nullable();
            $table->string('icon');
            $table->string('image')->nullable();
            $table->integer('position');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('label')->unique();
            $table->string('caption')->nullable();
            $table->string('image');
            $table->foreignId('category_id')->nullable()->index()->constrained();
            $table->foreignId('product_id')->nullable()->index()->constrained();
            $table->integer('position');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE banners ADD CHECK (num_nonnulls(category_id, product_id) = 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('homepage_blocks');
        Schema::dropIfExists('digital_keys');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('offers');
        Schema::dropIfExists('sellers');
        Schema::dropIfExists('products');
    }
};
