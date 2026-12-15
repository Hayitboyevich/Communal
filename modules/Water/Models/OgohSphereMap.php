<?php

namespace Modules\Water\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Apartment\Models\MonitoringType;

/**
 * Ogoh fuqaro sohasi -> protokol turi (Suv nazorati) yoki monitoring turi (Uy-joy nazorati).
 */
class OgohSphereMap extends Model
{
    protected $guarded = false;

    protected $casts = [
        'sphere_id' => 'integer',
        'protocol_type_id' => 'integer',
        'monitoring_type_id' => 'integer',
        'defect_id' => 'integer',
    ];

    public function protocolType(): BelongsTo
    {
        return $this->belongsTo(ProtocolType::class, 'protocol_type_id');
    }

    public function monitoringType(): BelongsTo
    {
        return $this->belongsTo(MonitoringType::class, 'monitoring_type_id');
    }

    public function defect(): BelongsTo
    {
        return $this->belongsTo(Defect::class, 'defect_id');
    }
}
