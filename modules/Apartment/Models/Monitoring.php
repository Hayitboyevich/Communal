<?php

namespace Modules\Apartment\Models;

use App\Constants\FineType;
use App\Models\District;
use App\Models\Document;
use App\Models\Image;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Apartment\Const\MonitoringHistoryType;
use Modules\Apartment\Enums\MonitoringStatusEnum;
use Modules\Apartment\Enums\OffenderTypeEnum;
use Modules\Water\Models\Decision;

class Monitoring extends Model
{
    protected $guarded = false;

    protected $casts = [
        'monitoring_status_id' => MonitoringStatusEnum::class,
    ];

    protected function casts(): array
    {
        return [
            'additional_files' => 'array',
            'inspection_files' => 'array',
            'offender_type' => OffenderTypeEnum::class,
            'is_home' => 'boolean',
        ];
    }

    public function getAdditionalFilesAttribute($value): array
    {
        $files = is_string($value) ? json_decode($value, true) : ($value ?? []);

        return collect($files)->map(fn($file) => [
            'url' => url('storage/' . $file['url']),
        ])->all();
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function apartmentHiddenEconomy()
    {
        return $this->belongsTo(ApartmentHiddenEconomy::class, 'apartment_hidden_economy_id', 'id');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function videos(): MorphMany
    {
        return $this->morphMany(Video::class, 'videoable');
    }
    public function monitoringType(): BelongsTo
    {
       return $this->belongsTo(MonitoringType::class, 'monitoring_type_id');
    }

    public function base(): BelongsTo
    {
        return $this->belongsTo(MonitoringBase::class, 'monitoring_base_id');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'company_id');
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class, 'apartment_id', 'home_id');
    }
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(MonitoringStatus::class, 'monitoring_status_id');
    }

    public function regulation(): HasOne
    {
        return $this->hasOne(Regulation::class, 'monitoring_id');
    }

    public function violation(): HasOne
    {
        return $this->hasOne(Violation::class, 'monitoring_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(MonitoringHistory::class, 'guid');
    }

    public function fine(): BelongsTo
    {
        return $this->belongsTo(Decision::class, 'decision_id');
    }
    public function confirmRegulationHistory()
    {
        return $this->hasOne(MonitoringHistory::class, 'guid')
            ->where('type', MonitoringHistoryType::CONFIRM_REGULATION)
            ->latest('created_at');
    }

    public function letter(): HasOne
    {
        return $this->hasOne(Letter::class);
    }

    /** Ogoh fuqarodan kelgan bo'lsa - murojaat va integratsiya holati */
    public function ogohAppeal(): HasOne
    {
        return $this->hasOne(\Modules\Water\Models\OgohAppeal::class, 'monitoring_id');
    }

}
