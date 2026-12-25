<?php

namespace Modules\Apartment\Http\Controllers;

use App\Constants\ErrorMessage;
use App\Constants\FineType;
use App\Enums\UserRoleEnum;
use App\Exports\MonitoringExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\MonitoringCreateSecondRequest;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Apartment\Enums\MonitoringStatusEnum;
use Modules\Apartment\Http\Requests\ChangeInspectorRequest;
use Modules\Apartment\Http\Requests\MonitoringAdminRequest;
use Modules\Apartment\Http\Requests\MonitoringChangeStatusRequest;
use Modules\Apartment\Http\Requests\MonitoringCreateRequest;
use Modules\Apartment\Http\Requests\RegulationViolationTypeRequest;
use Modules\Apartment\Http\Requests\ViolationRequest;
use Modules\Apartment\Http\Resources\MonitoringResource;
use Modules\Apartment\Models\Monitoring;
use Modules\Apartment\Models\Regulation;
use Modules\Apartment\Services\TurarJoySyncService;
use Modules\Apartment\Services\MonitoringService;
use Illuminate\Http\Request;
use Modules\Water\Http\Resources\FineResource;
use Modules\Water\Services\HistoryService;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class MonitoringController extends BaseController
{
    private HistoryService $historyService;

    public function __construct(
        protected MonitoringService   $service,
        protected TurarJoySyncService $turarJoySyncService
    )
    {
        $this->historyService = new HistoryService('monitoring_histories');
        parent::__construct();
    }

    /**
     * Monitoring kuzatuvchi faqat o'z viloyatini ko'radi: uning region_id si, boshqa rollarda null.
     */
    private function viewerRegionId(): ?int
    {
        if ((int)$this->roleId !== UserRoleEnum::MONITORING_VIEWER->value) {
            return null;
        }

        if (!$this->user->region_id) {
            throw new AuthorizationException('Foydalanuvchiga viloyat biriktirilmagan');
        }

        return (int)$this->user->region_id;
    }

    private function findVisible($id): Monitoring
    {
        $monitoring = $this->service->findById($id);
        $regionId = $this->viewerRegionId();

        if ($regionId && (int)$monitoring->region_id !== $regionId) {
            throw new AuthorizationException('Hududga tegishli emas');
        }

        return $monitoring;
    }

    public function index($id = null): JsonResponse
    {
        try {
            $filters = request()->only(['status', 'type', 'category', 'is_administrative', 'region_id', 'inspector_id', 'district_id', 'month', 'id', 'monitoring_type']);
            $monitorings = $id
                ? $this->findVisible($id)
                : $this->service->getAll($this->user, $this->roleId, $filters)->orderBy('created_at', 'desc')->paginate(request('per_page', 15));

            $resource = $id
                ? MonitoringResource::make($monitorings)
                : MonitoringResource::collection($monitorings);

            return $this->sendSuccess(
                $resource,
                $id ? 'Protocol retrieved successfully.' : 'Protocols retrieved successfully.',
                $id ? null : pagination($monitorings)
            );

        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function attachHomeId($id)
    {
        $filter = request()->only(['home_id']);
        $monitoring = $this->findVisible($id);
        if ($monitoring->apartment_id != null) return $this->sendError(ErrorMessage::ERROR_1, 'Home ID already attached.');
        $monitoring->apartment_id = $filter['home_id'];
        $monitoring->save();
        return $this->sendSuccess(MonitoringResource::make($monitoring), 'Home ID attached successfully.');
    }

    public function getMonth(): JsonResponse
    {
        try {
            $filters = request(['month', 'region_id', 'status']);
            $data = $this->service->getMonth($this->user, $this->roleId, $filters);
            return $this->sendSuccess($data, 'Success');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function count(): JsonResponse
    {
        try {
            $filters = request()->only(['status', 'is_administrative', 'type', 'category', 'region_id', 'district_id', 'id', 'monitoring_type']);
            $data = $this->service->count($this->user, $this->roleId, $filters);
            return $this->sendSuccess($data, 'Count');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function delete($id): JsonResponse
    {
        try {
            $monitoring = $this->service->findById($id);
            $monitoring->regulation()->delete();
            $monitoring->delete();
            return $this->sendSuccess(null, 'Monitoring deleted successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function changeInspector(ChangeInspectorRequest $request): JsonResponse
    {
        try {
            $this->service->changeInspector($this->user, $this->roleId, $request);
            return $this->sendSuccess(true, 'Monitoring changed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function change(MonitoringAdminRequest $request): JsonResponse
    {
        try {
            $data = $this->service->update($request);
            return $this->sendSuccess(MonitoringResource::make($data), 'Monitoring changed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }


    private function getMonitoringCounts($query, $group, $startDate = null, $endDate = null)
    {
        $violationsSub = DB::table('violations')
            ->selectRaw("
            monitoring_id,
            MAX(CASE WHEN deadline IS NOT NULL THEN 1 ELSE 0 END) AS has_deadline
        ")
            ->groupBy('monitoring_id');

        if ($startDate && $endDate) {
            $startDate = Carbon::parse($startDate)->startOfDay();
            $endDate = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('monitorings.created_at', [$startDate, $endDate]);
        }

        return $query
            ->leftJoinSub($violationsSub, 'vio', function ($join) {
                $join->on('vio.monitoring_id', '=', 'monitorings.id');
            })
            ->leftJoin('regulations', 'regulations.monitoring_id', '=', 'monitorings.id')
            ->selectRaw("
            $group as group_id,
            monitorings.monitoring_status_id,
            COUNT(DISTINCT monitorings.id) AS count,
            COUNT(DISTINCT regulations.id) as defect_count,

            COALESCE(SUM(vio.has_deadline), 0) AS fix_formed,
            SUM(CASE WHEN monitorings.step = 4 THEN 1 ELSE 0 END) AS fix_done,
            SUM(CASE WHEN monitorings.is_administrative = TRUE THEN 1 ELSE 0 END) AS fix_administrative,
            SUM(CASE WHEN monitorings.send_court = TRUE THEN 1 ELSE 0 END) AS fix_court,
            SUM(CASE WHEN monitorings.send_mib = TRUE THEN 1 ELSE 0 END) AS fix_mib,
            SUM(CASE WHEN monitorings.send_chora = TRUE THEN 1 ELSE 0 END) AS fixed
        ")
            ->groupBy($group, 'monitorings.monitoring_status_id')
            ->get();

    }

    private function getDecisionCounts($query, $group, $startDate = null, $endDate = null)
    {
        if ($startDate && $endDate) {
            $query->whereBetween('monitorings.created_at', [$startDate, $endDate]);
        }

        return $query
            ->join('decisions', 'decisions.id', '=', 'monitorings.decision_id')
            ->where('decisions.project_id', FineType::APARTMENT)
            ->selectRaw("
            $group as group_id,
            COUNT(decisions.id) AS decision_count,
            COUNT(decisions.id) FILTER (WHERE decisions.decision_status = 12) AS paid_count,
            COUNT(decisions.id) FILTER (WHERE decisions.decision_status != 12 OR decisions.decision_status IS NULL) AS unpaid_count,

            SUM(DISTINCT CASE WHEN decisions.decision_status IS NOT NULL THEN decisions.main_punishment_amount::numeric ELSE 0 END) AS total_amount,
            SUM(DISTINCT CASE WHEN decisions.decision_status = 12 THEN decisions.main_punishment_amount::numeric ELSE 0 END) AS paid_amount,
            SUM(DISTINCT CASE WHEN decisions.decision_status != 12 OR decisions.decision_status IS NULL THEN decisions.main_punishment_amount::numeric ELSE 0 END) AS unpaid_amount
        ")
            ->groupBy($group)
            ->get();
    }


    public function report($regionId = null): JsonResponse
    {
        try {
            $startDate = request('date_from');
            $endDate = request('date_to');
            $regionId = $this->viewerRegionId() ?? request('region_id');


            $regions = $regionId
                ? District::query()->where('region_id', $regionId)->orderBy('name_uz')->get(['id', 'name_uz'])
                : Region::all(['id', 'name_uz']);

            $group = $regionId ? 'monitorings.district_id' : 'monitorings.region_id';


            $userCounts = User::query()
                ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                ->where('user_roles.role_id', UserRoleEnum::APARTMENT_INSPECTOR->value)
                ->selectRaw(($regionId ? 'users.district_id' : 'users.region_id') . ' as group_id, COUNT(users.id) as count')
                ->groupBy('group_id')
                ->pluck('count', 'group_id');

            $monitoringCounts = $this->getMonitoringCounts(
                Monitoring::query(),
                $group,
                $startDate,
                $endDate
            )->groupBy('group_id');


            $decisionCounts = $this->getDecisionCounts(
                Monitoring::query(),
                $group,
                $startDate,
                $endDate
            )->pluck(null, 'group_id');

            $data = $regions->map(function ($region) use ($userCounts, $monitoringCounts, $decisionCounts) {
                $regionId = $region->id;
                $regionMonitoring = $monitoringCounts->get($regionId, collect());
                $regionDecision = $decisionCounts->get($regionId);
                $sumByStatus = fn($statuses) => $regionMonitoring->whereIn('monitoring_status_id', (array)$statuses)->sum('count');

                return [
                    'id' => $region->id,
                    'name' => $region->name_uz,
                    'inspector_count' => $userCounts->get($regionId, 0),

                    'all_monitorings' => $regionMonitoring->sum('count'),
                    'enter_result' => $sumByStatus([
                        MonitoringStatusEnum::ENTER_RESULT
                    ]),
                    'in_confirmation' => $sumByStatus([
                        MonitoringStatusEnum::CONFIRM_DEFECT
                    ]),
                    'not_defect' => $sumByStatus([
                        MonitoringStatusEnum::NOT_DEFECT
                    ]),
                    'confirm_result' => $sumByStatus([
                        MonitoringStatusEnum::CONFIRM_RESULT
                    ]),
                    'defect' => $sumByStatus([
                        MonitoringStatusEnum::DEFECT
                    ]),
                    'all_defect_count' => $regionMonitoring->sum('defect_count'),
                    'fix_formed' => $sumByStatus([
                        MonitoringStatusEnum::FORMED
                    ]),
                    'fix_done' => $sumByStatus([
                        MonitoringStatusEnum::DONE
                    ]),
                    'fix_administrative' => $sumByStatus([
                        MonitoringStatusEnum::ADMINISTRATIVE
                    ]),
                    'fix_court' => $sumByStatus([
                        MonitoringStatusEnum::COURT
                    ]),
                    'fix_mib' => $sumByStatus([
                        MonitoringStatusEnum::MIB
                    ]),

                    'fixed' => $sumByStatus([
                        MonitoringStatusEnum::FIXED
                    ]),

                    'decision_count' => $regionDecision->decision_count ?? 0,
                    'paid_count' => $regionDecision->paid_count ?? 0,
                    'unpaid_count' => $regionDecision->unpaid_count ?? 0,
                    'total_amount' => $regionDecision->total_amount ?? 0,
                    'paid_amount' => $regionDecision->paid_amount ?? 0,
                    'unpaid_amount' => $regionDecision->unpaid_amount ?? 0,

                ];
            });

            return $this->sendSuccess($data->values(), 'Data retrieved successfully');

        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }


    public function excel($id = null)
    {
        try {
            ini_set('memory_limit', '-1');
            ini_set('max_execution_time', 0);
            $filters = \request()->only(['date_from', 'date_to']);
            return Excel::download(new MonitoringExport($this->viewerRegionId() ?? $id, $filters), 'protocol.xlsx');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function location()
    {
        try {
            $filters = request()->only(['status', 'type', 'category', 'is_administrative', 'region_id', 'inspector_id', 'district_id', 'month', 'id', 'monitoring_type']);

            $all = $this->service->getAll($this->user, $this->roleId, $filters)->select(['id', 'lat', 'long', 'monitoring_status_id'])
                ->with([
                    'status:id,name'
                ])
                ->get();;
            return $this->sendSuccess($all, 'Data retrieved successfully');

        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }


    public function history($id): JsonResponse
    {
        try {
            $this->findVisible($id);
            $data = $this->service->history($id);
            return $this->sendSuccess($data, 'History');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function create(MonitoringCreateRequest $request): JsonResponse
    {
        try {
            $monitoring = $this->service->create($request);

            if ($monitoring->apartment?->home_integration) {
                $this->turarJoySyncService->sync($monitoring->apartment, 'create');
            }

            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring created successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function createSecond($id, MonitoringCreateSecondRequest $request): JsonResponse
    {
        try {
            $this->service->createSecond($id, $request);

            $monitoring = $this->service->findById($id);
            if ($monitoring->apartment?->home_integration) {
                $this->turarJoySyncService->sync($monitoring->apartment, 'second');
            }

            return $this->sendSuccess([], 'Monitoring created successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function createThird($id, ViolationRequest $request): JsonResponse
    {
        try {
            $this->service->createThird($id, $request);

            $monitoring = $this->service->findById($id);
            if ($monitoring->apartment?->home_integration) {
                $this->turarJoySyncService->syncNow($monitoring->apartment, 'third');
            }

            return $this->sendSuccess([], 'Monitoring violation successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function fine($id): JsonResponse
    {
        try {
            $monitoring = $this->service->findById($id);
            return $this->sendSuccess(FineResource::make($monitoring->fine), 'Success');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function confirm($id): JsonResponse
    {
        try {
            $monitoring = $this->service->confirm($id);
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring confirmed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function reject($id, Request $request): JsonResponse
    {
        try {
            $monitoring = $this->service->reject($id, $request);
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring confirmed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function confirmRegulation($id): JsonResponse
    {
        try {
            $monitoring = $this->service->confirmRegulation($id);
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring confirmed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function attach(): JsonResponse
    {
        try {
            $monitoring = $this->service->attach(\request('user_id'), \request('monitoring_id'));
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring attached successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function pdf($id): JsonResponse
    {
        try {
            $monitoring = $this->findVisible($id);
            $domain = URL::to('/monitoring-pdf') . '/' . $id;

            $qrImage = base64_encode(QrCode::format('png')->size(200)->generate($domain));
            $pdf = PDF::loadView('pdf.monitoring', compact('monitoring', 'qrImage'));
            $pdfOutput = $pdf->output();
            $pdfBase64 = base64_encode($pdfOutput);

            return $this->sendSuccess($pdfBase64, 'PDF');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function rejectRegulation($id, Request $request): JsonResponse
    {
        try {
            $monitoring = $this->service->rejectRegulation($id, $request);
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring confirmed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function changeStatus($id, MonitoringChangeStatusRequest $request): JsonResponse
    {
        try {
            $monitoring = $this->service->changeStatus($id, $request);
            return $this->sendSuccess(MonitoringResource::make($monitoring), 'Monitoring confirmed successfully.');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function editRegulationViolationType(RegulationViolationTypeRequest $request)
    {
        $validated = $request->validated();
        $regulation = Regulation::findOrFail($validated['regulation_id']);
        $old = $regulation->violation_type_id;
        try {
            $result = DB::transaction(function () use ($validated, $regulation, $old) {
                $regulation->violation_type_id = $validated['violation_type_id'];
                $regulation->edited_violation_type = true;
                $monitoring = Monitoring::findOrFail($regulation->monitoring_id);
                $this->historyService->createHistory($monitoring->id, $monitoring->monitoring_status_id->value, 22, now(), 'Regulation violation type changed from ' . $old . ' to ' . $validated['violation_type_id'] );
                $regulation->save();
                return $monitoring;
            });
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
        return $this->sendSuccess(MonitoringResource::make($result), 'Monitoring confirmed successfully.');
    }

}
