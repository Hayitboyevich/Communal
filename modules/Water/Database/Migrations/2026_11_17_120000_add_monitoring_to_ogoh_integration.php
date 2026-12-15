<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Ogoh fuqaro" integratsiyasi: Apartment moduli (monitoring) ham.
 *  ogoh_appeals.target      - protocol (Suv nazorati) | monitoring (Uy-joy nazorati)
 *  ogoh_appeals.monitoring_id
 *  ogoh_sphere_maps.monitoring_type_id (protocol_type_id endi majburiy emas)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ogoh_appeals', function (Blueprint $table) {
            $table->string('target', 20)->default('protocol')->after('ogoh_appeal_id')->comment('protocol | monitoring');
            $table->foreignId('monitoring_id')->nullable()->after('protocol_id')->index()->constrained('monitorings')->nullOnDelete();
        });

        Schema::table('ogoh_sphere_maps', function (Blueprint $table) {
            $table->bigInteger('protocol_type_id')->nullable()->change();
            $table->integer('monitoring_type_id')->nullable()->after('protocol_type_id');
        });
    }

    public function down(): void
    {
        Schema::table('ogoh_sphere_maps', function (Blueprint $table) {
            $table->dropColumn('monitoring_type_id');
        });

        Schema::table('ogoh_appeals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monitoring_id');
            $table->dropColumn('target');
        });
    }
};
