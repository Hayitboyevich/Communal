<?php

namespace Modules\Apartment\Services\Gasn;

use Illuminate\Support\Facades\DB;

/**
 * back-turarjoy.kommunal.uz/api/gasn/list -> apartments (kalit: home_id).
 *
 * Bor uylarda FAQAT yangilanadi:
 *   region_soato, district_soato, region_id, district_id, full_address, kommunal (jsonb);
 *   cadastral_number — faqat bizda bo'sh bo'lsa.
 * API'dagi null qiymat bizdagi to'ldirilgan qiymatni o'chirmaydi.
 * Yo'q uylar barcha maydonlari bilan yaratiladi
 * (+ mahalla, uy, old_cadaster_number; company_id = API bsk_id = companies.company_id).
 *
 * API'dagi apartment.region_id / district_id — aslida soato kodlari (1724 / 1724200).
 */
class GasnApartmentSyncService
{
    public function __construct(
        private readonly GasnListClient $client,
        private readonly SoatoResolver $soato,
    ) {
    }

    public function pages(int $fromPage = 1, int $maxPages = 0): \Generator
    {
        return $this->client->pages(config('services.turar_joy_list.url'), $fromPage, $maxPages);
    }

    /**
     * @return array{received:int, existing:int, created:int, updated:int, unchanged:int, skipped:array, unknown_soato:array}
     */
    public function processItems(array $items, bool $dryRun = false, bool $updateExisting = true): array
    {
        $stats = ['received' => count($items), 'existing' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => [], 'unknown_soato' => []];

        $rows = [];
        foreach ($items as $item) {
            $homeId = $item['apartment']['home_id'] ?? null;
            if (!$homeId) {
                $stats['skipped'][] = ['reason' => 'home_id yo\'q', 'gasn_id' => $item['apartment']['id'] ?? null];
                continue;
            }
            // API'da bir xil home_id takrorlanishi mumkin (masalan 206632) — oxirgisi olinadi
            $rows[(int) $homeId] = $item;
        }
        if (!$rows) return $stats;

        $existing = DB::table('apartments')
            ->whereIn('home_id', array_keys($rows))
            ->get(['id', 'home_id', 'cadastral_number', 'region_soato', 'district_soato', 'region_id', 'district_id',
                'full_address', 'kommunal'])
            ->keyBy(fn ($a) => (int) $a->home_id);
        $stats['existing'] = $existing->count();

        $now = now();
        $toInsert = [];
        $toUpdate = [];

        foreach ($rows as $homeId => $item) {
            $a = $item['apartment'];
            $regionSoato = GasnValue::clean($a['region_id'] ?? null);
            $districtSoato = GasnValue::clean($a['district_id'] ?? null);
            $place = $this->soato->resolve($regionSoato, $districtSoato);
            array_push($stats['unknown_soato'], ...$place['unknown']);

            // Bor uylarda ham yangilanadigan maydonlar
            $placeFields = array_filter([
                'region_soato' => $regionSoato,
                'district_soato' => $districtSoato,
                'region_id' => $place['region_id'],
                'district_id' => $place['district_id'],
                'full_address' => GasnValue::clean($a['full_address'] ?? null),
            ], fn ($v) => $v !== null);
            $cadastral = GasnValue::clean($a['cadastr_number'] ?? null);
            $kommunal = $item['kommunal'] ?? null;

            $current = $existing->get($homeId);

            if (!$current) {
                $companyId = $a['bsk_id'] ?? null;
                if (!$companyId) {
                    // apartments.company_id NOT NULL
                    $stats['skipped'][] = ['reason' => 'bsk_id yo\'q', 'home_id' => $homeId];
                    continue;
                }

                $toInsert[] = [
                    'home_id' => $homeId,
                    'company_id' => (int) $companyId,
                    'street_name' => GasnValue::clean($a['kucha'] ?? null),
                    'home_name' => GasnValue::clean($a['uy'] ?? null),
                    'uy' => GasnValue::clean($a['uy'] ?? null),
                    'mahalla' => GasnValue::clean($a['mahalla'] ?? null),
                    'old_cadaster_number' => GasnValue::clean($a['old_cadaster_number'] ?? null),
                    'kommunal' => $kommunal !== null ? json_encode($kommunal, JSON_UNESCAPED_UNICODE) : null,
                    'cadastral_number' => $cadastral,
                    'created_at' => $now,
                    'updated_at' => $now,
                ] + $placeFields;
                continue;
            }

            if (!$updateExisting) continue;

            $diff = GasnValue::diff((array) $current, $placeFields);

            if ($cadastral !== null && GasnValue::clean($current->cadastral_number) === null) {
                $diff['cadastral_number'] = $cadastral;
            }

            // jsonb kalit tartibini o'zgartiradi — massiv sifatida solishtiriladi
            if ($kommunal !== null && json_decode((string) $current->kommunal, true) != $kommunal) {
                $diff['kommunal'] = json_encode($kommunal, JSON_UNESCAPED_UNICODE);
            }

            if ($diff) {
                $toUpdate[$current->id] = $diff;
            } else {
                $stats['unchanged']++;
            }
        }

        $stats['unknown_soato'] = array_values(array_unique($stats['unknown_soato']));

        if ($dryRun) {
            $stats['created'] = count($toInsert);
            $stats['updated'] = count($toUpdate);
            return $stats;
        }

        DB::transaction(function () use ($toInsert, $toUpdate, $now, &$stats) {
            // Bir vaqtda boshqa jarayon yaratgan bo'lsa ham xato bermaydi (home_id unique)
            foreach (array_chunk($toInsert, 250) as $chunk) {
                $stats['created'] += DB::table('apartments')->insertOrIgnore($chunk);
            }
            foreach ($toUpdate as $id => $diff) {
                $stats['updated'] += DB::table('apartments')->where('id', $id)->update($diff + ['updated_at' => $now]);
            }
        });

        return $stats;
    }
}
