<?php

namespace Modules\Water\Models;

use App\Constants\FineType;
use App\Models\District;
use App\Models\Document;
use App\Models\Image;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Modules\Apartment\Models\Letter;
use Modules\Water\Enums\ProtocolStatusEnum;
use Modules\Water\Enums\ProtocolUserTypeEnum;

class Protocol extends Model
{
    protected $guarded = false;

    protected $casts = [
        'protocol_status_id' => ProtocolStatusEnum::class,
        'protocol_files' => 'array',
    ];


    protected function protocolFiles(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => collect(json_decode($value ?? '[]', true))
                ->map(fn ($file) => [
                    'url' => Storage::disk('public')->url($file['url']),
                ])
                ->all(),
        );
    }
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function videos(): MorphMany
    {
        return $this->morphMany(Video::class, 'videoable');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ProtocolStatus::class, 'protocol_status_id');
    }

    public function protocolType(): BelongsTo
    {
        return $this->belongsTo(ProtocolType::class, 'protocol_type_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ProtocolHistory::class, 'guid');
    }

    public function fine(): BelongsTo
    {
        return $this->belongsTo(Decision::class, 'decision_id');
    }

    public function defect(): BelongsTo
    {
        return $this->belongsTo(Defect::class, 'defect_id');
    }

    public function letter()
    {
        return $this->hasOne(Letter::class, 'protocol_id');
    }

    /** Ogoh fuqarodan kelgan bo'lsa - murojaat va integratsiya holati */
    public function ogohAppeal(): HasOne
    {
        return $this->hasOne(OgohAppeal::class, 'protocol_id');
    }

    /**
     * Javobgar turi: Jismoniy / Yuridik shaxs.
     * 1) user_type (2-qadamda saqlanadi)
     * 2) user_type bo'sh bo'lsa: INN yoki korxona nomi bor -> yuridik, JSHSHIR bor -> jismoniy
     */
    public function responsibleType(): ?ProtocolUserTypeEnum
    {
        if ($type = ProtocolUserTypeEnum::tryFrom((int) $this->user_type)) {
            return $type;
        }

        if (filled($this->inn) || filled($this->enterprise_name)) {
            return ProtocolUserTypeEnum::LEGAL;
        }

        if (filled($this->pin)) {
            return ProtocolUserTypeEnum::PHYSICAL;
        }

        return null;
    }
}
