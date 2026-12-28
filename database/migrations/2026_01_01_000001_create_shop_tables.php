<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('taager_id')->nullable()->unique();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('icon', 32)->default('🛍️');
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('taager_product_id')->nullable()->index();
            $table->string('taager_sku')->nullable()->unique();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('short_pitch', 500)->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->json('faqs')->nullable();
            $table->json('reviews')->nullable();
            $table->string('primary_image', 500)->nullable();
            $table->json('gallery')->nullable();
            $table->json('variants')->nullable();
            $table->decimal('taager_wholesale_price', 10, 2)->default(0);
            $table->decimal('selling_price', 10, 2)->default(0);
            $table->decimal('compare_at_price', 10, 2)->nullable();
            $table->decimal('profit', 10, 2)->default(0);
            $table->json('bundle_offers')->nullable();
            $table->integer('stock')->default(100);
            $table->unsignedTinyInteger('confirmation_rate')->default(98);
            $table->string('badge', 64)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('taager_raw')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('product_cross_sells', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('cross_sell_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 24)->default('cross_sell'); // cross_sell, upsell, bump
            $table->unsignedTinyInteger('discount_percent')->default(15);
            $table->string('pitch')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'cross_sell_product_id', 'type'], 'prod_cross_sell_unique');
        });

        Schema::create('governorates', function (Blueprint $table) {
            $table->id();
            $table->string('taager_province_id')->nullable()->unique();
            $table->string('name')->unique();
            $table->decimal('shipping_fee', 10, 2)->default(95);
            $table->string('delivery_days', 64)->default('2-4 أيام عمل');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('type', 24)->default('percent'); // percent, fixed, free_shipping
            $table->decimal('value', 10, 2)->default(0);
            $table->decimal('min_order', 10, 2)->default(0);
            $table->integer('uses')->default(0);
            $table->integer('max_uses')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('taager_order_id', 80)->nullable()->index();
            $table->string('taager_status', 64)->nullable();
            $table->string('taager_sync_status', 32)->default('pending'); // pending, synced, failed, local_only
            $table->json('taager_response')->nullable();
            $table->string('customer_name');
            $table->string('customer_phone', 32)->index();
            $table->string('customer_alt_phone', 32)->nullable();
            $table->foreignId('governorate_id')->nullable()->constrained('governorates')->nullOnDelete();
            $table->string('governorate_name', 100);
            $table->string('city_zone', 120)->nullable();
            $table->text('address');
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->decimal('shipping_fee', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->decimal('total_profit', 10, 2)->default(0);
            $table->string('coupon_code', 64)->nullable();
            $table->string('status', 32)->default('pending'); // pending, confirmed, shipping, delivered, cancelled, returned
            $table->unsignedBigInteger('source_product_id')->nullable();
            $table->boolean('upsell_accepted')->default(false);
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('taager_sku', 80)->nullable();
            $table->string('title');
            $table->string('variant_label', 120)->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->decimal('wholesale_price', 10, 2)->default(0);
            $table->decimal('line_total', 10, 2);
            $table->boolean('is_upsell')->default(false);
            $table->timestamps();
        });

        Schema::create('taager_settings', function (Blueprint $table) {
            $table->id();
            $table->string('api_base_url')->default('https://merchant.api.taager.com');
            $table->string('country_code', 10)->default('EGY');
            $table->string('email')->default('amrsleeem1@gmail.com');
            $table->string('taager_id', 64)->default('34439');
            $table->text('api_key')->nullable();
            $table->text('bearer_token')->nullable();
            $table->unsignedInteger('default_markup_percent')->default(35);
            $table->unsignedInteger('min_profit_egp')->default(60);
            $table->decimal('free_shipping_threshold', 10, 2)->default(999);
            $table->boolean('auto_push_orders')->default(true);
            $table->string('webhook_secret', 128)->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->string('last_sync_status', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('taager_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 64)->index();
            $table->string('status', 24)->default('success');
            $table->string('summary')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taager_sync_logs');
        Schema::dropIfExists('taager_settings');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('governorates');
        Schema::dropIfExists('product_cross_sells');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
