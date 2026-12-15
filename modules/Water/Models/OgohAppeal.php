<?php

namespace Modules\Water\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Apartment\Models\Monitoring;

/**
 * Ogoh fuqarodan kelgan murojaat va u bo'yicha yaratilgan protokol (Suv nazorati)
 * yoki monitoring (Uy-joy nazorati).
 */
class OgohAppeal extends Model
{
    const TARGET_PROTOCOL = 'protocol';
    const TARGET_MONITORING = 'monitoring';

    protected $guarded = false;

    protected $casts = [
        'payload' => 'array',
        'is_final' => 'boolean',
    ];

    public function protocol(): BelongsTo
    {
        return $this->belongsTo(Protocol::class, 'protocol_id');
    }

    public function monitoring(): BelongsTo
    {
        return $this->belongsTo(Monitoring::class, 'monitoring_id');
    }

    /** Ogoh fuqaroga beriladigan tashqi id: protokol yoki monitoring raqami */
    public function externalId(): string
    {
        return (string)($this->target === self::TARGET_MONITORING ? $this->monitoring_id : $this->protocol_id);
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(OgohCallback::class, 'ogoh_appeal_id');
    }

    public function lastCallback()
    {
        return $this->hasOne(OgohCallback::class, 'ogoh_appeal_id')->latestOfMany();
    }
}
