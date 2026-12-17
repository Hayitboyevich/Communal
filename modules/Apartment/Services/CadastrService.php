<?php

namespace Modules\Apartment\Services;

use App\Models\District;
use App\Models\Region;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Apartment\Services\Gasn\GasnValue;
use Modules\Apartment\Services\Gasn\SoatoResolver;
use RuntimeException;

/**
 * api.shaffofqurilish.uz/api/v1/get-cad-info — faqat POST.
 *
 * HTTP doim 200; natija result.data.code da:
 *   1 — topildi; 2 — "Kadastr raqami topilmadi" / "noto'g'ri formatda".
 * Eski kadastr raqami bilan so'ralsa ham topadi: cad_number — yangi, cad_number_old — eski.
 * home_id va BSK (company) qaytarmaydi.
 */
class CadastrService
{
    public function __construct(private readonly SoatoResolver $soato)
    {
    }

    /**
     * Topilmasa null. API ishlamasa RuntimeException.
     */
    public function find(string $cadNumber): ?array
    {
        try {
            $response = Http::withBasicAuth(config('apartment.cadastr.login'), config('apartment.cadastr.password'))
                ->acceptJson()
                ->timeout((int) config('apartment.cadastr.timeout', 15))
                ->post(config('apartment.cadastr.url'), ['cad_num' => $cadNumber]);
        } catch (\Throwable $e) {
            Log::error('Cadastr API ulanish xatosi', ['cad_num' => $cadNumber, 'error' => $e->getMessage()]);
            throw new RuntimeException('Kadastr xizmati bilan bog\'lanib bo\'lmadi');
        }

        $data = $response->json('result.data');

        if (!$response->successful() || !is_array($data)) {
            Log::error('Cadastr API xato', ['cad_num' => $cadNumber, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
            throw new RuntimeException('Kadastr xizmati xato javob qaytardi');
        }

        if ((int) ($data['code'] ?? 0) !== 1 || empty($data['cad_number'])) {
            return null;
        }

        return $data;
    }

    /**
     * Kadastr javobini mobil uchun bizning apartments maydonlariga moslaydi
     * (region_id/district_id — bizdagi id lar, soato orqali).
     */
    public function toApartment(array $data): array
    {
        $regionSoato = GasnValue::clean($data['region_id'] ?? null);
        $districtSoato = GasnValue::clean($data['district_id'] ?? null);
        $place = $this->soato->resolve($regionSoato, $districtSoato);

        return [
            'source' => 'cadastr',
            'id' => null,
            'home_id' => null,
            'cadastral_number' => GasnValue::clean($data['cad_number'] ?? null),
            'old_cadaster_number' => GasnValue::clean($data['cad_number_old'] ?? null),
            'full_address' => GasnValue::clean($data['address'] ?? null),
            'street_name' => GasnValue::clean($data['street'] ?? null),
            'home_name' => GasnValue::clean($data['dom_num'] ?? null),
            'uy' => GasnValue::clean($data['dom_num'] ?? null),
            'mahalla' => GasnValue::clean($data['neighborhood'] ?? null),
            // kadastrda BSK yo'q
            'company_id' => null,
            'company_name' => null,
            'region_id' => $place['region_id'],
            'region_name' => $place['region_id'] ? Region::query()->whereKey($place['region_id'])->value('name_uz') : null,
            'district_id' => $place['district_id'],
            'district_name' => $place['district_id'] ? District::query()->whereKey($place['district_id'])->value('name_uz') : null,
            'region_soato' => $regionSoato,
            'district_soato' => $districtSoato,
            // "1" — turar (Жилой), "2" — noturar
            'is_residential' => (string) ($data['vid'] ?? '') === '1',
            'object_type' => GasnValue::clean($data['vidText'] ?? null),
        ];
    }
}
