<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wc_api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('app_name')->default('Taager');
            $table->string('external_user_id')->nullable();
            $table->string('consumer_key', 128)->unique();
            $table->string('consumer_secret', 128);
            $table->string('permissions', 32)->default('read_write');
            $table->text('callback_url')->nullable();
            $table->text('return_url')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('wc_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Taager Webhook');
            $table->string('status', 24)->default('active');
            $table->string('topic', 64)->index(); // order.created, order.updated, product.updated
            $table->text('delivery_url');
            $table->string('secret', 191)->nullable();
            $table->string('api_version', 24)->default('wp_api_v3');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wc_webhooks');
        Schema::dropIfExists('wc_api_keys');
    }
};
