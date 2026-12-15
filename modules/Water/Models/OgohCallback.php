<?php

namespace Modules\Water\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ogoh fuqaroga yuboriladigan holat o'zgarishi (outbox).
 */
class OgohCallback extends Model
{
    const STATUS_PENDING = 0;
    const STATUS_SENT = 1;
    const STATUS_FAILED = 2;

    protected $guarded = false;

    protected $casts = [
        'request' => 'array',
        'response' => 'array',
        'occurred_at' => 'datetime',
        'next_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Navbatda',
            self::STATUS_SENT => 'Yuborildi',
            self::STATUS_FAILED => 'Xato',
        ];
    }

    public function appeal(): BelongsTo
    {
        return $this->belongsTo(OgohAppeal::class, 'ogoh_appeal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function history(): BelongsTo
    {
        return $this->belongsTo(ProtocolHistory::class, 'history_id');
    }
}
