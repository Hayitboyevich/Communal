<?php

namespace Modules\Water\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Water\Models\OgohCallback;

class OgohCallbackResource extends JsonResource
{
    const OGOH_STATUS_LABELS = [
        1 => "Ko'rib chiqilmoqda",
        2 => 'Hal qilindi',
        3 => 'Rad etildi',
        5 => 'Tushuntirish berildi',
    ];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'ogoh_status' => $this->ogoh_status,
            'ogoh_status_name' => $this->ogoh_status ? (self::OGOH_STATUS_LABELS[$this->ogoh_status] ?? null) : 'Xabar',
            'comment' => $this->comment,
            'status' => $this->status,
            'status_name' => OgohCallback::statusLabels()[$this->status] ?? null,
            'attempts' => $this->attempts,
            'next_attempt_at' => $this->next_attempt_at,
            'http_status' => $this->http_status,
            'last_error' => $this->last_error,
            'user' => $this->user ? ['id' => $this->user->id, 'full_name' => trim("{$this->user->surname} {$this->user->name}")] : null,
            'can_retry' => $this->status === OgohCallback::STATUS_FAILED,
            'occurred_at' => $this->occurred_at,
            'sent_at' => $this->sent_at,
            'created_at' => $this->created_at,
        ];
    }
}
