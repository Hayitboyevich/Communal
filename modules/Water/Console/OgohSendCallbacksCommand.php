<?php

namespace Modules\Water\Console;

use Illuminate\Console\Command;
use Modules\Water\Services\OgohIntegrationService;

/**
 * Ogoh fuqaroga yuborilmay qolgan holat o'zgarishlarini yuboradi (har daqiqa, bootstrap/app.php).
 */
class OgohSendCallbacksCommand extends Command
{
    protected $signature = 'ogoh:send-callbacks {--limit=50}';

    protected $description = "Ogoh fuqaroga navbatdagi holat o'zgarishlarini yuborish";

    public function handle(OgohIntegrationService $service): int
    {
        $stats = $service->processQueue((int)$this->option('limit'));
        $this->info(now()->format('Y-m-d H:i:s') . " yuborildi: {$stats['sent']}, xato: {$stats['failed']}");
        return self::SUCCESS;
    }
}
