<?php

namespace Modules\Water\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Suv nazorat tizimidan (api.shq.uz) hududlar kesimida avariyalar sonini oladi.
 * Ma'lumot bazaga saqlanmaydi — har so'rovda tashqi API dan olinadi.
 */
class AccidentReportService
{
    /**
     * @return array{items: array<int, array{row_no:int, name:string, loss_count:int}>, total_count:int, period:array}
     *
     * @throws RuntimeException
     */
    public function getByRegions(string $dateFrom, string $dateTo): array
    {
        $config = config('services.suv_nazorat');

        if (empty($config['url']) || empty($config['username']) || empty($config['password'])) {
            throw new RuntimeException('Suv nazorat API sozlamalari (.env) to\'ldirilmagan');
        }

        try {
            $response = Http::withBasicAuth($config['username'], $config['password'])
                ->acceptJson()
                ->asJson()
                ->timeout($config['timeout'] ?? 30)
                ->post($config['url'], [
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Suv nazorat API ga ulanib bo\'lmadi: ' . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new RuntimeException('Suv nazorat API xatolik qaytardi (HTTP ' . $response->status() . ')');
        }

        $data = $response->json();

        if (!is_array($data) || !($data['success'] ?? false) || !isset($data['items']) || !is_array($data['items'])) {
            throw new RuntimeException('Suv nazorat API dan noto\'g\'ri javob keldi');
        }

        $items = collect($data['items'])
            ->map(fn ($item) => [
                'row_no' => (int) ($item['row_no'] ?? 0),
                'name' => (string) ($item['name'] ?? ''),
                'loss_count' => (int) ($item['loss_count'] ?? 0),
            ])
            ->sortBy('row_no')
            ->values()
            ->all();

        return [
            'items' => $items,
            'total_count' => (int) ($data['total_count'] ?? array_sum(array_column($items, 'loss_count'))),
            'period' => $data['period'] ?? ['date_from' => $dateFrom, 'date_to' => $dateTo],
        ];
    }
}
