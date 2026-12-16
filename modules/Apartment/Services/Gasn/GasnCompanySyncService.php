<?php

namespace Modules\Apartment\Services\Gasn;

use Illuminate\Support\Facades\DB;

/**
 * back-turarjoy.kommunal.uz/api/gasn/bsk-list -> companies.
 *
 * Faqat bizda yo'q BSK lar yaratiladi; bor kompaniyalar yangilanmaydi.
 *
 * Moslik kaliti: API "bsk_id" = companies.company_id (API "id" — GASN ichki id, ishlatilmaydi).
 * Soato konvensiyasi (companies jadvalida avvaldan shunday):
 *   companies.country_soato = viloyat soatosi (API region_soato)
 *   companies.region_soato  = tuman soatosi   (API district_soato)
 */
class GasnCompanySyncService
{
    public function __construct(
        private readonly GasnListClient $client,
        private readonly SoatoResolver $soato,
    ) {
    }

    public function pages(int $fromPage = 1, int $maxPages = 0): \Generator
    {
        return $this->client->pages(config('services.turar_joy_list.bsk_url'), $fromPage, $maxPages);
    }

    /**
     * $updateExisting e'tiborga olinmaydi — RunsGasnSync bilan bir xil imzo uchun.
     *
     * @return array{received:int, existing:int, created:int, updated:int, unchanged:int, skipped:array, unknown_soato:array}
     */
    public function processItems(array $items, bool $dryRun = false, bool $updateExisting = false): array
    {
        $stats = ['received' => count($items), 'existing' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => [], 'unknown_soato' => []];

        $rows = [];
        foreach ($items as $item) {
            $bskId = $item['bsk_id'] ?? null;
            if (!$bskId) {
                $stats['skipped'][] = ['reason' => 'bsk_id yo\'q', 'gasn_id' => $item['id'] ?? null];
                continue;
            }
            $rows[(int) $bskId] = $item;
        }
        if (!$rows) return $stats;

        $existing = array_flip(DB::table('companies')
            ->whereIn('company_id', array_keys($rows))
            ->pluck('company_id')
            ->map(fn ($id) => (int) $id)
            ->all());
        $stats['existing'] = count($existing);
        $stats['unchanged'] = count($existing);

        $now = now();
        $toInsert = [];

        foreach ($rows as $bskId => $item) {
            if (isset($existing[$bskId])) continue;

            $regionSoato = GasnValue::clean($item['region_soato'] ?? null);
            $districtSoato = GasnValue::clean($item['district_soato'] ?? null);
            $place = $this->soato->resolve($regionSoato, $districtSoato);
            array_push($stats['unknown_soato'], ...$place['unknown']);

            $toInsert[] = [
                'company_id' => $bskId,
                'region_id' => $place['region_id'],
                'district_id' => $place['district_id'],
                'country_soato' => $regionSoato,
                'region_soato' => $districtSoato,
                'company_name' => GasnValue::clean($item['name'] ?? null),
                'company_adress' => GasnValue::clean($item['address'] ?? null),
                'company_director' => GasnValue::clean($item['director'] ?? null),
                'company_phone' => GasnValue::clean($item['phone'] ?? null),
                'company_tin' => GasnValue::clean($item['tin'] ?? null),
                'company_account' => GasnValue::clean($item['account'] ?? null),
                'company_mfo' => GasnValue::clean($item['mfo'] ?? null),
                'company_bank' => GasnValue::clean($item['bank'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $stats['unknown_soato'] = array_values(array_unique($stats['unknown_soato']));

        if ($dryRun) {
            $stats['created'] = count($toInsert);
            return $stats;
        }

        if ($toInsert) {
            DB::table('companies')->insert($toInsert);
            $stats['created'] = count($toInsert);
        }

        return $stats;
    }
}
