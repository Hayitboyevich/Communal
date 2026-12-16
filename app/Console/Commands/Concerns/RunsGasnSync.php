<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Log;

/**
 * GASN paginatsiyali sinxronizatsiya sikli (companies:sync-gasn, apartments:sync-gasn).
 *
 * Servisda pages(from, max): Generator va processItems(items, dryRun, updateExisting): array bo'lishi kerak.
 */
trait RunsGasnSync
{
    protected function runGasnSync(object $service, string $logKey): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $updateExisting = $this->hasOption('create-only') && !$this->option('create-only');
        $fromPage = max(1, (int) $this->option('from-page'));
        $maxPages = max(0, (int) $this->option('max-pages'));

        $total = ['received' => 0, 'existing' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        $unknownSoato = [];
        $resumePage = $fromPage;

        if ($dryRun) $this->warn('DRY RUN — DB ga hech narsa yozilmaydi.');

        try {
            foreach ($service->pages($fromPage, $maxPages) as $page => $paginator) {
                $resumePage = $page;
                $stats = $service->processItems($paginator['data'] ?? [], $dryRun, $updateExisting);

                foreach (['received', 'existing', 'created', 'updated', 'unchanged'] as $k) $total[$k] += $stats[$k];
                $total['skipped'] += count($stats['skipped']);
                array_push($unknownSoato, ...$stats['unknown_soato']);

                if ($stats['skipped']) Log::warning("{$logKey} skipped", ['page' => $page, 'items' => $stats['skipped']]);

                $this->line(sprintf(
                    '[%d/%d] keldi: %d | bizda bor: %d | yaratildi: %d | yangilandi: %d | o\'zgarmadi: %d | o\'tkazildi: %d',
                    $page, (int) ($paginator['last_page'] ?? $page), $stats['received'], $stats['existing'],
                    $stats['created'], $stats['updated'], $stats['unchanged'], count($stats['skipped'])
                ));
                $resumePage = $page + 1;
            }
        } catch (\Throwable $e) {
            Log::error($logKey, ['page' => $resumePage, 'error' => $e->getMessage()]);
            $this->error($e->getMessage());
            $this->line("Davom ettirish uchun: --from-page={$resumePage}");
            $this->printTotals($total, $dryRun);
            return self::FAILURE;
        }

        $this->printTotals($total, $dryRun);

        $unknownSoato = array_values(array_unique($unknownSoato));
        if ($unknownSoato) {
            $this->warn('Bizda topilmagan soato kodlari (region_id/district_id bo\'sh qoldi): ' . implode(', ', $unknownSoato));
        }

        return self::SUCCESS;
    }

    private function printTotals(array $total, bool $dryRun): void
    {
        $this->newLine();
        $this->table(
            ['API dan keldi', 'Bizda bor edi', $dryRun ? 'Yaratilardi' : 'Yaratildi', $dryRun ? 'Yangilanardi' : 'Yangilandi', 'O\'zgarmadi', 'O\'tkazildi'],
            [[$total['received'], $total['existing'], $total['created'], $total['updated'], $total['unchanged'], $total['skipped']]]
        );
    }
}
