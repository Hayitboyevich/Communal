<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsGasnSync;
use Illuminate\Console\Command;
use Modules\Apartment\Services\Gasn\GasnApartmentSyncService;

/**
 * Avval companies:sync-gasn ishga tushiring (yangi uylar company_id si companies da bo'lishi uchun).
 *
 * Misollar:
 *   php artisan apartments:sync-gasn --dry-run        // faqat solishtirish, DB ga yozmaydi
 *   php artisan apartments:sync-gasn                  // bor uylarni yangilaydi, yo'qlarini yaratadi
 *   php artisan apartments:sync-gasn --create-only    // faqat yo'q uylarni yaratadi
 *   php artisan apartments:sync-gasn --from-page=40   // to'xtagan joydan davom etish
 */
class SyncGasnApartmentsCommand extends Command
{
    use RunsGasnSync;

    protected $signature = 'apartments:sync-gasn
        {--dry-run : DB ga yozmasdan faqat solishtirish}
        {--create-only : Mavjud uylarni yangilamaslik, faqat yo\'qlarini yaratish}
        {--from-page=1 : Qaysi sahifadan boshlash}
        {--max-pages=0 : Nechta sahifa (0 = hammasi)}';

    protected $description = 'GASN (back-turarjoy /gasn/list) uylarini home_id bo\'yicha apartments ga yangilaydi/yaratadi';

    public function handle(GasnApartmentSyncService $service): int
    {
        return $this->runGasnSync($service, 'apartments:sync-gasn');
    }
}
