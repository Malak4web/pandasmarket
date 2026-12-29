<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('governorates', function (Blueprint $table) {
            if (!Schema::hasColumn('governorates', 'safka_city_id')) {
                $table->string('safka_city_id', 64)->nullable()->after('taager_province_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('governorates', function (Blueprint $table) {
            if (Schema::hasColumn('governorates', 'safka_city_id')) {
                $table->dropColumn('safka_city_id');
            }
        });
    }
};
