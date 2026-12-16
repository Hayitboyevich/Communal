<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bizning apartments da yo'q (kadastr API dan topilgan) uy uchun yaratilgan monitoring
 * shu kadastr raqami bilan saqlanadi — apartment yaratilmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitorings', function (Blueprint $table) {
            $table->string('cadastral_number', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('monitorings', function (Blueprint $table) {
            $table->dropIndex(['cadastral_number']);
            $table->dropColumn('cadastral_number');
        });
    }
};
