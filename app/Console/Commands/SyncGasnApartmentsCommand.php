<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Apartment\Services\GasnApartmentSyncService;

/**
 * Misollar:
 *   php artisan apartments:sync-gasn --dry-run           // faqat solishtirish, DB ga yozmaydi
 *   php artisan apartments:sync-gasn                     // bizda yo'q uylarni yaratadi
 *   php artisan apartments:sync-gasn --update-existing   // + mavjudlarida kommunal/uy/mahalla/kadastrni yangilaydi
 *   php artisan apartments:sync-gasn --from-page=40      // to'xtagan joydan davom etish
 */
class SyncGasnApartmentsCommand extends Command
{
    protected $signature = 'apartments:sync-gasn
        {--dry-run : DB ga yozmasdan faqat solishtirish}
        {--update-existing : Mavjud uylarda yangi maydonlarni ham to\'ldirish}
        {--from-page=1 : Qaysi sahifadan boshlash}
        {--max-pages=0 : Nechta sahifa (0 = hammasi)}';

    protected $description = 'GASN (back-turarjoy) apartments ro\'yxatini bizdagi apartments bilan solishtirib, yo\'qlarini yaratadi';

    public function handle(GasnApartmentSyncService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updateExisting = (bool) $this->option('update-existing');
        $page = max(1, (int) $this->option('from-page'));
        $maxPages = (int) $this->option('max-pages');

        $total = ['received' => 0, 'existing' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0];
        $unknownSoato = [];
        $processedPages = 0;

        if ($dryRun) $this->warn('DRY RUN — DB ga hech narsa yozilmaydi.');

        do {
            try {
                $paginator = $service->fetchPage($page);
            } catch (\Throwable $e) {
                Log::error('apartments:sync-gasn', ['page' => $page, 'error' => $e->getMessage()]);
                $this->error($e->getMessage());
                $this->line("Davom ettirish uchun: --from-page={$page}");
                return self::FAILURE;
            }

            $stats = $service->processItems($paginator['data'] ?? [], $dryRun, $updateExisting);

            foreach (['received', 'existing', 'created', 'updated'] as $k) $total[$k] += $stats[$k];
            $total['skipped'] += count($stats['skipped']);
            $unknownSoato = array_merge($unknownSoato, $stats['unknown_soato']);

            if ($stats['skipped']) Log::warning('apartments:sync-gasn skipped', ['page' => $page, 'items' => $stats['skipped']]);

            $lastPage = (int) ($paginator['last_page'] ?? $page);
            $this->line(sprintf(
                '[%d/%d] keldi: %d | bizda bor: %d | yaratildi: %d | yangilandi: %d | o\'tkazildi: %d',
                $page, $lastPage, $stats['received'], $stats['existing'], $stats['created'], $stats['updated'], count($stats['skipped'])
            ));

            $processedPages++;
            $hasNext = !empty($paginator['next_page_url']) || $page < $lastPage;
            $page++;
        } while ($hasNext && ($maxPages === 0 || $processedPages < $maxPages));

        $this->newLine();
        $this->table(
            ['API dan keldi', 'Bizda bor edi', $dryRun ? 'Yaratilardi' : 'Yaratildi', 'Yangilandi', 'O\'tkazib yuborildi'],
            [[$total['received'], $total['existing'], $total['created'], $total['updated'], $total['skipped']]]
        );

        $unknownSoato = array_values(array_unique($unknownSoato));
        if ($unknownSoato) {
            $this->warn('Bizda topilmagan soato kodlari (region_id/district_id bo\'sh qoldi): ' . implode(', ', $unknownSoato));
        }

        return self::SUCCESS;
    }
}
