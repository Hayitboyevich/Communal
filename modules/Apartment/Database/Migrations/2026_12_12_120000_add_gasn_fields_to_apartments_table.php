<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * back-turarjoy.kommunal.uz/api/gasn/list dan keladigan maydonlar.
 *
 * Eslatma: kadastr raqami uchun alohida "cadastr_number" ustuni ochilmadi —
 * 2026_11_04 migratsiyasida qo'shilgan "cadastral_number" ishlatiladi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->jsonb('kommunal')->nullable();
            $table->string('uy')->nullable();
            $table->text('mahalla')->nullable();
            $table->string('old_cadaster_number', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->dropIndex(['old_cadaster_number']);
            $table->dropColumn(['kommunal', 'uy', 'mahalla', 'old_cadaster_number']);
        });
    }
};
