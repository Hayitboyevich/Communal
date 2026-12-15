<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Ogoh fuqaro" integratsiyasi.
 *  ogoh_appeals      - ogoh fuqarodan kelgan murojaat <-> protokol bog'lanishi
 *  ogoh_callbacks    - ogoh fuqaroga yuboriladigan holat o'zgarishlari (outbox, qayta urinish bilan)
 *  ogoh_sphere_maps  - ogoh fuqaro sohasi -> protokol turi (va kamchilik turi)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ogoh_appeals', function (Blueprint $table) {
            $table->id();
            $table->string('integration_code', 50)->comment('ogoh fuqarodagi tizim kodi: suv, ujk ...');
            $table->bigInteger('ogoh_appeal_id')->comment('ogoh fuqarodagi murojaat raqami');
            $table->foreignId('protocol_id')->nullable()->index()->constrained('protocols')->nullOnDelete();
            $table->string('callback_url');
            $table->jsonb('payload')->comment('ogoh fuqaro yuborgan so\'rov');
            $table->boolean('is_final')->default(false)->comment('yakuniy holat ogoh fuqaroga yuborilgan');
            $table->timestamps();

            $table->unique(['integration_code', 'ogoh_appeal_id']);
        });

        Schema::create('ogoh_callbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ogoh_appeal_id')->index()->constrained('ogoh_appeals')->cascadeOnDelete();
            $table->bigInteger('history_id')->nullable()->comment('protocol_histories.id');
            $table->string('event_id', 100)->unique();
            $table->tinyInteger('ogoh_status')->nullable()->comment('ogoh fuqaro statusi: 1, 2, 3, 5; null - xabar');
            $table->text('comment')->nullable();
            $table->bigInteger('user_id')->nullable()->comment('qo\'lda xabar yuborgan foydalanuvchi');
            $table->timestamp('occurred_at');
            $table->tinyInteger('status')->default(0)->comment('0 navbatda, 1 yuborildi, 2 xato');
            $table->smallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->smallInteger('http_status')->nullable();
            $table->jsonb('request')->nullable();
            $table->jsonb('response')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('ogoh_sphere_maps', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('sphere_id')->unique()->comment('ogoh fuqarodagi soha (yoki bo\'lim) id si');
            $table->string('sphere_name')->nullable();
            $table->foreignId('protocol_type_id')->constrained('protocol_types')->cascadeOnDelete();
            $table->integer('defect_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ogoh_sphere_maps');
        Schema::dropIfExists('ogoh_callbacks');
        Schema::dropIfExists('ogoh_appeals');
    }
};
