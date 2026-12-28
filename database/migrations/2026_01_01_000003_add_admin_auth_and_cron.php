<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'is_admin')) {
                $table->boolean('is_admin')->default(false)->after('password');
            }
            if (!Schema::hasColumn('users', 'api_token')) {
                $table->string('api_token', 128)->nullable()->unique()->after('remember_token');
            }
        });

        Schema::table('taager_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('taager_settings', 'cron_secret')) {
                $table->string('cron_secret', 128)->nullable()->after('webhook_secret');
            }
            if (!Schema::hasColumn('taager_settings', 'daily_sync_enabled')) {
                $table->boolean('daily_sync_enabled')->default(true)->after('cron_secret');
            }
            if (!Schema::hasColumn('taager_settings', 'daily_sync_time')) {
                $table->string('daily_sync_time', 10)->default('03:00')->after('daily_sync_enabled');
            }
        });

        // Ensure default Admin user exists immediately upon migration on production
        $adminEmail = strtolower(env('ADMIN_EMAIL', 'amrsleeem1@gmail.com'));
        $adminPassword = env('ADMIN_PASSWORD', 'Panda@2026!Admin');
        $exists = DB::table('users')->where('email', $adminEmail)->first();
        if (!$exists) {
            DB::table('users')->insert([
                'name' => 'Amr Sleem (Admin)',
                'email' => $adminEmail,
                'password' => Hash::make($adminPassword),
                'is_admin' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('users')->where('id', $exists->id)->update(['is_admin' => true]);
        }

        // Ensure cron_secret is set
        DB::table('taager_settings')
            ->whereNull('cron_secret')
            ->update(['cron_secret' => 'cron_' . Str::random(36)]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'api_token']);
        });
        Schema::table('taager_settings', function (Blueprint $table) {
            $table->dropColumn(['cron_secret', 'daily_sync_enabled', 'daily_sync_time']);
        });
    }
};
