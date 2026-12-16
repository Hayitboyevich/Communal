<?php

namespace Modules\Apartment\Services\Gasn;

use App\Models\District;
use App\Models\Region;

/**
 * Viloyat/tuman soato kodlarini bizdagi regions/districts id lariga aylantiradi.
 */
class SoatoResolver
{
    /** @var array<string, int> */
    private array $regions = [];

    /** @var array<string, District> */
    private array $districts = [];

    public function __construct()
    {
        // 14 viloyat / ~200 tuman — bir marta yuklab olinadi
        $this->regions = Region::query()->whereNotNull('soato')->pluck('id', 'soato')
            ->mapWithKeys(fn ($id, $soato) => [(string) $soato => (int) $id])->all();
        $this->districts = District::query()->whereNotNull('soato')->get(['id', 'region_id', 'soato'])
            ->keyBy(fn ($d) => (string) $d->soato)->all();
    }

    /**
     * @return array{region_id: ?int, district_id: ?int, unknown: string[]}
     */
    public function resolve(?string $regionSoato, ?string $districtSoato): array
    {
        $district = $districtSoato ? ($this->districts[$districtSoato] ?? null) : null;
        $regionId = $regionSoato ? ($this->regions[$regionSoato] ?? null) : null;

        $unknown = [];
        if ($regionSoato && !$regionId) $unknown[] = "region:{$regionSoato}";
        if ($districtSoato && !$district) $unknown[] = "district:{$districtSoato}";

        return [
            'region_id' => $regionId ?? ($district ? (int) $district->region_id : null),
            'district_id' => $district ? (int) $district->id : null,
            'unknown' => $unknown,
        ];
    }
}
