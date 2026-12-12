<?php

namespace Modules\Apartment\Services;

use App\Models\District;
use App\Models\Region;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Apartment\Models\Apartment;
use RuntimeException;

/**
 * back-turarjoy.kommunal.uz/api/gasn/list dagi uylarni bizning apartments bilan solishtiradi
 * va bizda yo'q (home_id bo'yicha) uylarni yaratadi.
 */
class GasnApartmentSyncService
{
    /** Yangilanishda tegiladigan ustunlar (--update-existing) */
    private const UPDATE_COLUMNS = ['kommunal', 'uy', 'mahalla', 'old_cadaster_number', 'cadastral_number'];

    public function fetchPage(int $page): array
    {
        $response = Http::withBasicAuth(
            config('services.turar_joy_list.login'),
            config('services.turar_joy_list.password')
        )
            ->acceptJson()
            ->timeout((int) config('services.turar_joy_list.timeout', 60))
            ->retry(3, 2000, throw: false)
            ->get(config('services.turar_joy_list.url'), ['page' => $page]);

        if (!$response->successful() || !$response->json('status')) {
            throw new RuntimeException("GASN list API xato qaytardi (page={$page}, status={$response->status()}): "
                . mb_substr($response->body(), 0, 500));
        }

        return $response->json('data') ?? [];
    }

    /**
     * Bitta sahifani qayta ishlaydi.
     *
     * @return array{received:int, existing:int, created:int, updated:int, skipped:array, unknown_soato:array}
     */
    public function processItems(array $items, bool $dryRun = false, bool $updateExisting = false): array
    {
        $stats = ['received' => count($items), 'existing' => 0, 'created' => 0, 'updated' => 0, 'skipped' => [], 'unknown_soato' => []];

        $rows = [];
        foreach ($items as $item) {
            $a = $item['apartment'] ?? [];
            $homeId = $a['home_id'] ?? null;

            if (!$homeId) {
                $stats['skipped'][] = ['reason' => 'home_id yo\'q', 'gasn_id' => $a['id'] ?? null];
                continue;
            }
            $rows[(int) $homeId] = $item;
        }

        if (!$rows) return $stats;

        $existingIds = Apartment::query()
            ->whereIn('home_id', array_keys($rows))
            ->pluck('home_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $existing = array_flip($existingIds);
        $stats['existing'] = count($existingIds);

        [$regions, $districts] = $this->resolveSoato($rows);
        $now = now();

        $toInsert = [];
        $toUpdate = [];

        foreach ($rows as $homeId => $item) {
            $a = $item['apartment'];
            $newFields = [
                'kommunal' => isset($item['kommunal']) ? json_encode($item['kommunal'], JSON_UNESCAPED_UNICODE) : null,
                'uy' => $a['uy'] ?? null,
                'mahalla' => $a['mahalla'] ?? null,
                'old_cadaster_number' => $a['old_cadaster_number'] ?? null,
                'cadastral_number' => $a['cadastr_number'] ?? null,
            ];

            if (isset($existing[$homeId])) {
                if ($updateExisting) {
                    $toUpdate[] = ['home_id' => $homeId] + $newFields;
                }
                continue;
            }

            $companyId = $a['bsk_id'] ?? null;
            if (!$companyId) {
                // apartments.company_id NOT NULL
                $stats['skipped'][] = ['reason' => 'bsk_id yo\'q', 'home_id' => $homeId];
                continue;
            }

            $regionSoato = isset($a['region_id']) ? (string) $a['region_id'] : null;
            $districtSoato = isset($a['district_id']) ? (string) $a['district_id'] : null;
            $district = $districtSoato ? ($districts[$districtSoato] ?? null) : null;
            $regionId = $regionSoato ? ($regions[$regionSoato] ?? null) : null;

            if ($regionSoato && !$regionId) $stats['unknown_soato'][] = "region:{$regionSoato}";
            if ($districtSoato && !$district) $stats['unknown_soato'][] = "district:{$districtSoato}";

            $toInsert[] = [
                'home_id' => $homeId,
                'company_id' => (int) $companyId,
                'street_name' => $a['kucha'] ?? null,
                'home_name' => $a['uy'] ?? null,
                'region_soato' => $regionSoato,
                'district_soato' => $districtSoato,
                'region_id' => $regionId ?? $district?->region_id,
                'district_id' => $district?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $newFields;
        }

        $stats['unknown_soato'] = array_values(array_unique($stats['unknown_soato']));

        if ($dryRun) {
            $stats['created'] = count($toInsert);
            $stats['updated'] = count($toUpdate);
            return $stats;
        }

        DB::transaction(function () use ($toInsert, $toUpdate, &$stats) {
            foreach (array_chunk($toInsert, 250) as $chunk) {
                // ON CONFLICT DO NOTHING — parallel yaratilgan bo'lsa ham xato bermaydi
                $stats['created'] += DB::table('apartments')->insertOrIgnore($chunk);
            }

            // upsert ishlatilmaydi: Postgres ON CONFLICT dan oldin company_id NOT NULL ni tekshiradi
            $now = now();
            foreach ($toUpdate as $row) {
                $stats['updated'] += DB::table('apartments')
                    ->where('home_id', $row['home_id'])
                    ->update(Arr::only($row, self::UPDATE_COLUMNS) + ['updated_at' => $now]);
            }
        });

        return $stats;
    }

    private function resolveSoato(array $rows): array
    {
        $regionSoatos = array_values(array_unique(array_filter(array_map(
            fn ($r) => isset($r['apartment']['region_id']) ? (string) $r['apartment']['region_id'] : null, $rows
        ))));
        $districtSoatos = array_values(array_unique(array_filter(array_map(
            fn ($r) => isset($r['apartment']['district_id']) ? (string) $r['apartment']['district_id'] : null, $rows
        ))));

        $regions = $regionSoatos
            ? Region::query()->whereIn('soato', $regionSoatos)->pluck('id', 'soato')->mapWithKeys(fn ($id, $s) => [(string) $s => $id])->all()
            : [];

        $districts = $districtSoatos
            ? District::query()->whereIn('soato', $districtSoatos)->get(['id', 'region_id', 'soato'])->keyBy(fn ($d) => (string) $d->soato)->all()
            : [];

        return [$regions, $districts];
    }
}
