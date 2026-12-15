<?php

namespace Modules\Water\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Water\Models\OgohCallback;

/**
 * Ro'yxat uchun qisqa, detail = true bo'lsa to'liq (asl so'rov va callbacklar bilan).
 * target = protocol -> "protocol" bloki, target = monitoring -> "monitoring" bloki (ikkinchisi null).
 */
class OgohAppealResource extends JsonResource
{
    public bool $detail = false;

    public function detail(): static
    {
        $this->detail = true;
        return $this;
    }

    public function toArray(Request $request): array
    {
        $payload = $this->payload ?? [];
        $protocol = $this->protocol;
        $monitoring = $this->monitoring;
        $callbacks = $this->relationLoaded('callbacks') ? $this->callbacks : $this->callbacks()->get();
        $person = fn($user) => $user ? ['id' => $user->id, 'full_name' => trim("{$user->surname} {$user->name}")] : null;

        $data = [
            'id' => $this->id,
            'ogoh_appeal_id' => $this->ogoh_appeal_id,
            'integration_code' => $this->integration_code,
            'target' => $this->target,
            'content' => $payload['content'] ?? null,
            'applicant' => [
                'full_name' => $payload['applicant']['full_name'] ?? null,
                'phone_number' => $payload['applicant']['phone_number'] ?? null,
            ],
            'sphere' => [
                'id' => $payload['sphere']['id'] ?? null,
                'name' => $payload['sphere']['name'] ?? null,
                'parent_name' => $payload['sphere']['parent_name'] ?? null,
            ],
            'protocol' => $protocol ? [
                'id' => $protocol->id,
                'status' => $protocol->status ? ['id' => $protocol->status->id, 'name' => $protocol->status->name] : null,
                'protocol_type' => $protocol->protocolType ? ['id' => $protocol->protocolType->id, 'name' => $protocol->protocolType->name] : null,
                'inspector' => $person($protocol->inspector),
                'region' => $protocol->region ? ['id' => $protocol->region->id, 'name' => $protocol->region->name_uz] : null,
                'district' => $protocol->district ? ['id' => $protocol->district->id, 'name' => $protocol->district->name_uz] : null,
                'is_finished' => (bool)$protocol->is_finished,
            ] : null,
            'monitoring' => $monitoring ? [
                'id' => $monitoring->id,
                'status' => $monitoring->status ? ['id' => $monitoring->status->id, 'name' => $monitoring->status->name] : null,
                'monitoring_type' => $monitoring->monitoringType ? ['id' => $monitoring->monitoringType->id, 'name' => $monitoring->monitoringType->name] : null,
                // monitoringda inspektor = user_id (monitoring/attach)
                'inspector' => $person($monitoring->user),
                'region' => $monitoring->region ? ['id' => $monitoring->region->id, 'name' => $monitoring->region->name_uz] : null,
                'district' => $monitoring->district ? ['id' => $monitoring->district->id, 'name' => $monitoring->district->name_uz] : null,
                'step' => $monitoring->step,
            ] : null,
            'sync' => [
                'is_final' => $this->is_final,
                'pending' => $callbacks->where('status', OgohCallback::STATUS_PENDING)->count(),
                'failed' => $callbacks->where('status', OgohCallback::STATUS_FAILED)->count(),
                'last_sent_at' => $callbacks->where('status', OgohCallback::STATUS_SENT)->max('sent_at'),
            ],
            'created_at' => $this->created_at,
        ];

        if ($this->detail) {
            $data['location'] = $payload['location'] ?? null;
            $data['files'] = $payload['files'] ?? [];
            $data['ogoh_created_at'] = $payload['created_at'] ?? null;
            $data['callbacks'] = OgohCallbackResource::collection($callbacks->sortByDesc('id')->values());
        }

        return $data;
    }
}
