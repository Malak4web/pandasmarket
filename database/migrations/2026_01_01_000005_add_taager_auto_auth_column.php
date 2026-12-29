<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taager_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('taager_settings', 'password_encrypted')) {
                $table->text('password_encrypted')->nullable()->after('bearer_token');
            }
        });
    }

    public function down(): void
    {
        Schema::table('taager_settings', function (Blueprint $table) {
            if (Schema::hasColumn('taager_settings', 'password_encrypted')) {
                $table->dropColumn('password_encrypted');
            }
        });
    }
};
