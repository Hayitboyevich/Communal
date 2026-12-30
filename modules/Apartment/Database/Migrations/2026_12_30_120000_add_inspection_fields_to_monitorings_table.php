<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BASE_NAME = "Tadbirkorni o'rganish";

    public function up(): void
    {
        Schema::table('monitorings', function (Blueprint $table) {
            $table->string('inspection_number')->nullable()->comment('"YAGONA DAVLAT NAZORATI" AT tekshiruv raqami');
            $table->tinyInteger('offender_type')->nullable()->comment('Huquqbuzar: 1 - BSK, 2 - Boshqa');
            $table->jsonb('inspection_files')->nullable()->comment('Tekshiruv fayllari');
            $table->boolean('is_home')->default(false)->comment('Xonadon: true bo\'lsa address_commit (kvartira) majburiy');
        });

        if (!DB::table('monitoring_bases')->where('name', self::BASE_NAME)->exists()) {
            DB::table('monitoring_bases')->insert([
                'name' => self::BASE_NAME,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // monitoring_bases yozuvi qoldiriladi: unga monitoringlar bog'langan bo'lishi mumkin
        Schema::table('monitorings', function (Blueprint $table) {
            $table->dropColumn(['inspection_number', 'offender_type', 'inspection_files', 'is_home']);
        });
    }
};
