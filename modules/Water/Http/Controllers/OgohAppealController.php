<?php

namespace Modules\Water\Http\Controllers;

use App\Constants\ErrorMessage;
use App\Enums\UserRoleEnum;
use App\Http\Controllers\BaseController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Apartment\Contracts\MonitoringRepositoryInterface;
use Modules\Water\Contracts\ProtocolRepositoryInterface;
use Modules\Water\Http\Resources\OgohAppealResource;
use Modules\Water\Http\Resources\OgohCallbackResource;
use Modules\Water\Http\Resources\OgohSphereMapResource;
use Modules\Water\Models\OgohAppeal;
use Modules\Water\Models\OgohCallback;
use Modules\Water\Models\OgohSphereMap;
use Modules\Water\Services\OgohIntegrationService;

/**
 * Ogoh fuqarodan kelgan murojaatlar - frontend uchun API.
 * Ko'rinish huquqi protokollar (ProtocolRepository::all) va monitoringlar (MonitoringRepository::all) bilan bir xil.
 */
class OgohAppealController extends BaseController
{
    /** Xabar yuborish huquqi */
    const MESSAGE_ROLES = [
        UserRoleEnum::ADMIN, UserRoleEnum::SUPER_ADMIN, UserRoleEnum::MANAGER, UserRoleEnum::INSPECTOR,
        UserRoleEnum::APARTMENT_MANAGER, UserRoleEnum::APARTMENT_INSPECTOR,
    ];
    /** Qayta yuborish va soha -> tur sozlamasi */
    const ADMIN_ROLES = [UserRoleEnum::ADMIN, UserRoleEnum::SUPER_ADMIN];

    public function __construct(
        protected OgohIntegrationService $service,
        protected ProtocolRepositoryInterface $protocols,
        protected MonitoringRepositoryInterface $monitorings,
    )
    {
        parent::__construct();
    }

    public function index($id = null): JsonResponse
    {
        try {
            if ($id) {
                $appeal = $this->visible()->with(['protocol', 'monitoring', 'callbacks.user'])->findOrFail($id);
                return $this->sendSuccess(OgohAppealResource::make($appeal)->detail(), 'Ogoh appeal retrieved successfully.');
            }

            $appeals = $this->filter($this->visible(), request())
                ->with([
                    'protocol.status', 'protocol.protocolType', 'protocol.inspector', 'protocol.region', 'protocol.district',
                    'monitoring.status', 'monitoring.monitoringType', 'monitoring.user', 'monitoring.region', 'monitoring.district',
                    'callbacks',
                ])
                ->orderByDesc('id')
                ->paginate(request('per_page', 15));

            return $this->sendSuccess(OgohAppealResource::collection($appeals), 'Ogoh appeals retrieved successfully.', pagination($appeals));
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    /** Protokol sahifasidan: shu protokol ogoh fuqarodan kelganmi */
    public function byProtocol($protocolId): JsonResponse
    {
        return $this->byTarget('protocol_id', $protocolId);
    }

    /** Monitoring sahifasidan: shu monitoring ogoh fuqarodan kelganmi */
    public function byMonitoring($monitoringId): JsonResponse
    {
        return $this->byTarget('monitoring_id', $monitoringId);
    }

    private function byTarget(string $column, $id): JsonResponse
    {
        try {
            $appeal = $this->visible()->with(['protocol', 'monitoring', 'callbacks.user'])->where("ogoh_appeals.$column", $id)->first();
            return $this->sendSuccess($appeal ? OgohAppealResource::make($appeal)->detail() : null, 'Ogoh appeal.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function count(): JsonResponse
    {
        try {
            $query = $this->filter($this->visible(), request());
            $byProtocolStatus = $query->clone()
                ->join('protocols', 'protocols.id', '=', 'ogoh_appeals.protocol_id')
                ->selectRaw('protocols.protocol_status_id as status, count(*) as cnt')
                ->groupBy('protocols.protocol_status_id')
                ->pluck('cnt', 'status');
            $byMonitoringStatus = $query->clone()
                ->join('monitorings', 'monitorings.id', '=', 'ogoh_appeals.monitoring_id')
                ->selectRaw('monitorings.monitoring_status_id as status, count(*) as cnt')
                ->groupBy('monitorings.monitoring_status_id')
                ->pluck('cnt', 'status');

            return $this->sendSuccess([
                'all' => $query->clone()->count(),
                'protocol' => $query->clone()->where('ogoh_appeals.target', OgohAppeal::TARGET_PROTOCOL)->count(),
                'monitoring' => $query->clone()->where('ogoh_appeals.target', OgohAppeal::TARGET_MONITORING)->count(),
                'finished' => $query->clone()->where('ogoh_appeals.is_final', true)->count(),
                'in_progress' => $query->clone()->where('ogoh_appeals.is_final', false)->count(),
                'sync_pending' => $query->clone()->whereHas('callbacks', fn($q) => $q->where('status', OgohCallback::STATUS_PENDING))->count(),
                'sync_failed' => $query->clone()->whereHas('callbacks', fn($q) => $q->where('status', OgohCallback::STATUS_FAILED))->count(),
                'by_protocol_status' => $byProtocolStatus,
                'by_monitoring_status' => $byMonitoringStatus,
            ], 'Ogoh appeals count.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    /** Fuqaroga status siz xabar (masalan aniqlik kiritish) */
    public function message(Request $request, $id): JsonResponse
    {
        if (!$this->hasRole(self::MESSAGE_ROLES)) {
            return $this->sendError('Ruxsat yo\'q', [], 403);
        }
        $data = $request->validate(['comment' => 'required|string|min:5|max:1990']);
        try {
            $appeal = $this->visible()->findOrFail($id);
            $callback = $this->service->queue($appeal, null, $data['comment'], null, null, $this->user->id);
            return $this->sendSuccess(OgohCallbackResource::make($callback->fresh('user')), 'Message queued.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function retry($callbackId): JsonResponse
    {
        if (!$this->hasRole(self::ADMIN_ROLES)) {
            return $this->sendError('Ruxsat yo\'q', [], 403);
        }
        try {
            $callback = OgohCallback::query()->whereIn('ogoh_appeal_id', $this->visible()->select('ogoh_appeals.id'))->findOrFail($callbackId);
            if ($callback->status !== OgohCallback::STATUS_FAILED) {
                return $this->sendError('Faqat xato bilan tugaganini qayta yuborish mumkin', [], 422);
            }
            $this->service->retry($callback);
            return $this->sendSuccess(OgohCallbackResource::make($callback->fresh('user')), 'Retried.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------ soha -> protokol/monitoring turi

    public function sphereMaps(): JsonResponse
    {
        try {
            $maps = OgohSphereMap::query()->with(['protocolType', 'monitoringType', 'defect'])->orderBy('sphere_id')->get();
            return $this->sendSuccess(OgohSphereMapResource::collection($maps), 'Sphere maps.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function sphereMapSave(Request $request): JsonResponse
    {
        if (!$this->hasRole(self::ADMIN_ROLES)) {
            return $this->sendError('Ruxsat yo\'q', [], 403);
        }
        $data = $request->validate([
            'sphere_id' => 'required|integer|min:1',
            'sphere_name' => 'nullable|string|max:255',
            'protocol_type_id' => 'nullable|required_without:monitoring_type_id|integer|exists:protocol_types,id',
            'monitoring_type_id' => 'nullable|required_without:protocol_type_id|integer|exists:monitoring_types,id',
            'defect_id' => 'nullable|integer|exists:defects,id',
        ]);
        try {
            $map = OgohSphereMap::query()->updateOrCreate(['sphere_id' => $data['sphere_id']], $data + [
                'protocol_type_id' => null, 'monitoring_type_id' => null, 'defect_id' => null,
            ]);
            return $this->sendSuccess(OgohSphereMapResource::make($map->load(['protocolType', 'monitoringType', 'defect'])), 'Sphere map saved.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function sphereMapDelete($id): JsonResponse
    {
        if (!$this->hasRole(self::ADMIN_ROLES)) {
            return $this->sendError('Ruxsat yo\'q', [], 403);
        }
        try {
            OgohSphereMap::query()->findOrFail($id)->delete();
            return $this->sendSuccess(true, 'Sphere map deleted.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    // ------------------------------------------------------------------ yordamchilar

    /** Foydalanuvchi ko'ra oladigan protokol yoki monitoringga bog'langan murojaatlar */
    private function visible()
    {
        $protocolIds = $this->protocols->all($this->user, (int)$this->roleId)->select('id');
        $monitoringIds = $this->monitorings->all($this->user, (int)$this->roleId)->select('id');
        return OgohAppeal::query()->where(function ($q) use ($protocolIds, $monitoringIds) {
            $q->whereIn('ogoh_appeals.protocol_id', $protocolIds)
                ->orWhereIn('ogoh_appeals.monitoring_id', $monitoringIds);
        });
    }

    private function filter($query, Request $request)
    {
        return $query
            ->when($request->filled('target'), fn($q) => $q->where('ogoh_appeals.target', $request->target))
            ->when($request->filled('integration_code'), fn($q) => $q->where('ogoh_appeals.integration_code', $request->integration_code))
            ->when($request->filled('ogoh_appeal_id'), fn($q) => $q->where('ogoh_appeals.ogoh_appeal_id', $request->ogoh_appeal_id))
            ->when($request->filled('protocol_id'), fn($q) => $q->where('ogoh_appeals.protocol_id', $request->protocol_id))
            ->when($request->filled('monitoring_id'), fn($q) => $q->where('ogoh_appeals.monitoring_id', $request->monitoring_id))
            ->when($request->filled('is_final'), fn($q) => $q->where('ogoh_appeals.is_final', filter_var($request->is_final, FILTER_VALIDATE_BOOLEAN)))
            ->when($request->filled('status'), fn($q) => $q->whereHas('protocol', fn($p) => $p->where('protocol_status_id', $request->status)))
            ->when($request->filled('monitoring_status'), fn($q) => $q->whereHas('monitoring', fn($m) => $m->where('monitoring_status_id', $request->monitoring_status)))
            ->when($request->filled('region_id'), fn($q) => $q->where(fn($w) => $w
                ->whereHas('protocol', fn($p) => $p->where('region_id', $request->region_id))
                ->orWhereHas('monitoring', fn($m) => $m->where('region_id', $request->region_id))))
            ->when($request->filled('district_id'), fn($q) => $q->where(fn($w) => $w
                ->whereHas('protocol', fn($p) => $p->where('district_id', $request->district_id))
                ->orWhereHas('monitoring', fn($m) => $m->where('district_id', $request->district_id))))
            ->when($request->filled('sync'), function ($q) use ($request) {
                $status = ['pending' => OgohCallback::STATUS_PENDING, 'failed' => OgohCallback::STATUS_FAILED][$request->sync] ?? null;
                if ($status !== null) {
                    $q->whereHas('callbacks', fn($c) => $c->where('status', $status));
                }
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = trim($request->search);
                $q->where(function ($w) use ($s) {
                    if (ctype_digit($s)) {
                        $w->orWhere('ogoh_appeals.ogoh_appeal_id', (int)$s)
                            ->orWhere('ogoh_appeals.protocol_id', (int)$s)
                            ->orWhere('ogoh_appeals.monitoring_id', (int)$s);
                    }
                    $w->orWhereRaw("ogoh_appeals.payload->'applicant'->>'full_name' ILIKE ?", ["%$s%"])
                        ->orWhereRaw("ogoh_appeals.payload->'applicant'->>'phone_number' ILIKE ?", ["%$s%"]);
                });
            })
            ->when($request->filled('date_from'), fn($q) => $q->whereDate('ogoh_appeals.created_at', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn($q) => $q->whereDate('ogoh_appeals.created_at', '<=', $request->date_to));
    }

    private function hasRole(array $roles): bool
    {
        return in_array((int)$this->roleId, array_map(fn($r) => $r->value, $roles), true);
    }
}
