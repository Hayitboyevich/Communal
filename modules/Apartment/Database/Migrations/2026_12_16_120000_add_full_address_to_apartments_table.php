<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * back-turarjoy.kommunal.uz/api/gasn/list dagi apartment.full_address
 * (masalan: "Тараккиёт МФЙ, Ўзбекистон шох кўчаси, 15-уй").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->text('full_address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('apartments', function (Blueprint $table) {
            $table->dropColumn('full_address');
        });
    }
};
