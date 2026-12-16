<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RunsGasnSync;
use Illuminate\Console\Command;
use Modules\Apartment\Services\Gasn\GasnCompanySyncService;

/**
 * Misollar:
 *   php artisan companies:sync-gasn --dry-run        // faqat solishtirish, DB ga yozmaydi
 *   php artisan companies:sync-gasn                  // bizda yo'q BSK larni yaratadi (borlari yangilanmaydi)
 */
class SyncGasnCompaniesCommand extends Command
{
    use RunsGasnSync;

    protected $signature = 'companies:sync-gasn
        {--dry-run : DB ga yozmasdan faqat solishtirish}
        {--from-page=1 : Qaysi sahifadan boshlash}
        {--max-pages=0 : Nechta sahifa (0 = hammasi)}';

    protected $description = 'GASN (back-turarjoy /gasn/bsk-list) BSK laridan bizda yo\'qlarini (bsk_id = companies.company_id) yaratadi';

    public function handle(GasnCompanySyncService $service): int
    {
        return $this->runGasnSync($service, 'companies:sync-gasn');
    }
}
