<?php

namespace Modules\Apartment\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApartmentResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        return [
            'source' => 'local',
            'id' => $this->id,
            'company_id' => $this->company_id,
            'company_name' => $this->company?->company_name,
            'full_address' => $this->full_address,
            'region_id' => $this->region_id,
            'region_name' => $this->region?->name_uz,
            'district_id' => $this->district_id,
            'district_name' => $this->district?->name_uz,
            'street_name' => $this->street_name,
            'street_id' => $this->street_id,
            'home_name' => $this->home_name,
            'home_id' => $this->home_id,
            'region_soato' => $this->region_soato,
            'district_soato' => $this->district_soato,
            'cadastral_number' => $this->cadastral_number,
            'old_cadaster_number' => $this->old_cadaster_number,
            'mahalla' => $this->mahalla,
            'uy' => $this->uy,
            'kommunal' => $this->kommunal,
        ];
    }
}
