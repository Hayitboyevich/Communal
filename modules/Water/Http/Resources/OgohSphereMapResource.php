<?php

namespace Modules\Water\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OgohSphereMapResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sphere_id' => $this->sphere_id,
            'sphere_name' => $this->sphere_name,
            'protocol_type' => $this->protocolType ? ['id' => $this->protocolType->id, 'name' => $this->protocolType->name] : null,
            'monitoring_type' => $this->monitoringType ? ['id' => $this->monitoringType->id, 'name' => $this->monitoringType->name] : null,
            'defect' => $this->defect ? ['id' => $this->defect->id, 'name' => $this->defect->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
