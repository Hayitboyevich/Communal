<?php

namespace Modules\Apartment\Services;

use App\Http\Requests\MonitoringCreateSecondRequest;
use App\Http\Requests\MonitoringMyHomeRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\ImageResource;
use App\Models\Role;
use App\Models\User;
use App\Services\FileService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Modules\Apartment\Const\MonitoringHistoryType;
use Modules\Apartment\Contracts\MonitoringRepositoryInterface;
use Modules\Apartment\Enums\MonitoringStatusEnum;
use Modules\Apartment\Http\Requests\ChangeInspectorRequest;
use Modules\Apartment\Http\Requests\MonitoringAdminRequest;
use Modules\Apartment\Http\Requests\MonitoringChangeStatusRequest;
use Modules\Apartment\Http\Requests\MonitoringCreateRequest;
use Modules\Apartment\Http\Requests\ViolationRequest;
use Modules\Apartment\Http\Resources\RegulationResource;
use Modules\Apartment\Http\Resources\ViolationResource;
use Modules\Apartment\Models\Monitoring;
use Modules\Apartment\Models\MonitoringHistory;
use Modules\Apartment\Models\MonitoringStatus;
use Modules\Water\Const\ProtocolHistoryType;
use Modules\Water\Const\Step;
use Modules\Water\Http\Resources\FineResource;
use Modules\Water\Models\ProtocolStatus;
use Modules\Water\Services\HistoryService;
use Illuminate\Http\Request;

class MonitoringService
{
    private HistoryService $historyService;

    public function __construct(
        protected MonitoringRepositoryInterface $repository,
        protected FileService                   $fileService
    )
    {
        $this->historyService = new HistoryService('monitoring_histories');
    }

    public function getAll($user, $roleId, $filters = [])
    {
        $query = $this->repository->all($user, $roleId);
        return $this->repository->filter($query, $filters);
    }

    public function findById(?int $id)
    {
        return $this->repository->findById($id);
    }

    public function create(MonitoringCreateRequest $request)
    {
        DB::beginTransaction();
        try {
            $monitoring = $this->repository->create($request->except('images', 'docs', 'inspection_files'));
            $this->saveInspectionFiles($monitoring, $request->file('inspection_files'));
            $this->saveImages($monitoring, $request['images'], 'monitoring/images');
            $this->saveFiles($monitoring, $request['docs'], 'monitoring/files');
            $this->createHistory($monitoring, MonitoringHistoryType::CREATE_FIRST);
            DB::commit();
            return $monitoring;
        } catch (\Exception $exception) {
            DB::rollBack();
            throw  $exception;
        }
    }

    public function update(MonitoringAdminRequest $request)
    {
        return DB::transaction(function () use ($request) {

            $validated = $request->validated();
            $monitoring = $this->repository->findById($validated['id']);

            $meta = [];
            $monitoringData = [];

            if (!empty($validated['deadline']) && $monitoring->violation) {
                $meta['deadline'] = $monitoring->violation->deadline;

                $monitoring->violation->update([
                    'deadline' => $validated['deadline'],
                ]);
            }

            if (!empty($validated['monitoring_type_id'])) {
                $meta['monitoring_type_id'] = $monitoring->monitoring_type_id;

                $monitoringData['monitoring_type_id'] = $validated['monitoring_type_id'];
            }

            if (array_key_exists('long_term', $validated)) {
                $meta['long_term'] = $monitoring->long_term;
                $meta['long_term_type'] = $validated['long_term_type'] ?? null;

                $monitoringData['long_term'] = $validated['long_term'];
                $monitoringData['long_term_type'] = $validated['long_term_type'] ?? null;
            }

            if ($monitoringData) {
                $this->repository->update($monitoring->id, $monitoringData);
            }

            if ($meta) {
                $historyId = $this->createHistory(
                    $monitoring,
                    MonitoringHistoryType::CHANGE,
                    $validated['comment'] ?? null,
                    $meta
                );

                if ($historyId) {
                    $monitoringHistory = MonitoringHistory::find($historyId);

                    if (!empty($validated['images'])) {
                        $this->saveImages(
                            $monitoringHistory,
                            $validated['images'],
                            'monitoring-history/images'
                        );
                    }

                    if (!empty($validated['docs'])) {
                        $this->saveFiles(
                            $monitoringHistory,
                            $validated['docs'],
                            'monitoring-history/files'
                        );
                    }
                }
            }

            return $monitoring->fresh(['violation']);
        });
    }


    public function createBasic(MonitoringMyHomeRequest $request)
    {
        DB::beginTransaction();
        try {
            $monitoring = $this->repository->create($request->except('images', 'docs', 'region', 'district'));
            if ($request['images']) {
                $this->saveImages($monitoring, $request['images'], 'monitoring/images');
            }
            if ($request['docs']) {
                $this->saveFiles($monitoring, $request['docs'], 'monitoring/files');
            }
            $this->createHistory($monitoring, MonitoringHistoryType::CREATE_FIRST);
            DB::commit();
            return $monitoring;
        }catch (\Exception $exception){
            DB::rollBack();
            throw  $exception;
        }
    }

    public function getMonth($user, $roleId, $filters)
    {
        try {
            $query = $this->repository->all($user, $roleId)
                ->with('violation');
            return $this->repository
                ->filter($query, $filters)
                ->get()
                ->map(function ($monitoring) {
                    return [
                        'id' => $monitoring->id,
                        'status' => $monitoring->monitoring_status_id,
                        'deadline' => $monitoring->violation?->deadline,
                        'send_court' => $monitoring->send_court,
                        'step' => $monitoring->step
                    ];
                });

        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function attach($userId, $monitoringId)
    {
        try {
            $monitoring = $this->repository->attach($userId, $monitoringId);
            $this->createHistory($monitoring, MonitoringHistoryType::ATTACH);
            return $monitoring;
        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function history($id)
    {
        try {
            $monitoring = $this->findById($id);
            return $monitoring->histories->map(function ($history) {
                return [
                    'id' => $history->id,
                    'comment' => $history->content->comment,
                    'user' => $history->content->user ? User::query()->find($history->content->user, ['name', 'surname', 'middle_name']) : null,
                    'role' => $history->content->role ? Role::query()->find($history->content->role, ['name', 'description']) : null,
                    'status' => $history->content->status ? MonitoringStatus::query()->find($history->content->status, ['id', 'name']) : null,
                    'type' => $history->type,
                    'files' => $history->documents ? DocumentResource::collection($history->documents): null,
                    'images' =>$history->images ? ImageResource::collection($history->images): null,
                    'is_change' => $history->type ? MonitoringHistoryType::getLabel($history->type) : null,
                    'created_at' => $history->created_at,
                ];
            })->sortByDesc('created_at')->values();

        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function createSecond($id, MonitoringCreateSecondRequest $request)
    {
        try {
            return $this->repository->createSecond($id, $request->all());
        } catch (\Exception $exception) {
            throw  $exception;
        }
    }

    public function confirm($id)
    {
        try {
            $monitoring = $this->repository->confirm($id);
            $this->createHistory($monitoring, MonitoringHistoryType::CONFIRM_VIOLATION);
            return $monitoring;
        } catch (\Exception $exception) {
            throw  $exception;
        }
    }

    public function reject($id, Request $request)
    {
        try {
            $monitoring = $this->repository->reject($id);
            $historyId = $this->createHistory($monitoring, MonitoringHistoryType::REJECT_VIOLATION_NOT_DETECTED, $request['comment']);
            $monitoringHistory = MonitoringHistory::query()->find($historyId);
            if (isset($request['images'])){
                $this->saveImages($monitoringHistory, $request['images'], 'monitoring-history/images');
            }

            if (isset($request['docs'])){
                $this->saveFiles($monitoringHistory, $request['docs'], 'monitoring-history/files');
            }
            return$monitoring;

        } catch (\Exception $exception) {
            throw  $exception;
        }
    }

    public function changeInspector($user, $roleId, ChangeInspectorRequest $request)
    {
        DB::beginTransaction();
        try {
            foreach ($request->monitoringIds as $monitoringId) {
                $monitoring = $this->findById($monitoringId);
                $oldInspectorId = $monitoring->user_id;
                $this->repository->update($monitoring->id, ['user_id' => $request->inspector_id, 'send_my_home' => null]);
                $historyId = $this->createHistory($monitoring, MonitoringHistoryType::CHANGE_INSPECTOR, $request['comment'], ['old' =>  $oldInspectorId, 'new' =>  $request->inspector_id,]);
                $monitoringHistory = MonitoringHistory::query()->find($historyId);
                if (isset($request['files'])){
                    $this->saveFiles($monitoringHistory, $request['files'], 'monitoring/change-inspector/files');
                }
            }
            DB::commit();
            return true;
        }catch (\Exception $exception){
            DB::rollBack();
            throw  $exception;
        }
    }

    public function changeStatus($id, MonitoringChangeStatusRequest $request)
    {
        try {
            $monitoring = $this->repository->changeStatus($id, $request->monitoring_status_id);

            $historyId = null;
            $statusId = $request->monitoring_status_id;

            if ($statusId ==MonitoringStatusEnum::CONFIRM_RESULT->value) {
                $historyId = $this->createHistory(
                    $monitoring,
                    type: MonitoringHistoryType::REGULATION_NOT_DETECTED,
                    comment: $request['comment'] ?? null
                );
            } elseif ($statusId ==MonitoringStatusEnum::COURT->value) {
                $this->repository->update($monitoring->id,
                    [
                        'treatment_number' => $request['treatment_number'] ?? null,
                        'treatment_date' => $request['treatment_date'] ?? null,
                    ]);
                $historyId = $this->createHistory(
                    $monitoring,
                    type: MonitoringHistoryType::SEND_COURT,
                    comment: $request['comment'] ?? null
                );
            }
            elseif ($statusId ==MonitoringStatusEnum::MIB->value) {
                $historyId = $this->createHistory(
                    $monitoring,
                    type: MonitoringHistoryType::SEND_MIIB,
                    comment: $request['comment'] ?? null
                );
            }
            elseif ($statusId == MonitoringStatusEnum::FIXED->value) {
                $historyId = $this->createHistory(
                    $monitoring,
                    type: MonitoringHistoryType::DONE,
                    comment: $request['comment'] ?? null
                );
            }

            elseif ($statusId ==MonitoringStatusEnum::DONE->value) {
                $historyId = $this->createHistory(
                    $monitoring,
                    type: MonitoringHistoryType::DONE,
                    comment: $request['comment'] ?? null
                );
            }

            if ($historyId) {
                $monitoringHistory = MonitoringHistory::query()->find($historyId);

                if (!empty($request['images'])) {
                    $this->saveImages($monitoringHistory, $request['images'], 'monitoring-history/images');
                }

                if (!empty($request['docs'])) {
                    $this->saveFiles($monitoringHistory, $request['docs'], 'monitoring-history/files');
                }
            }

            return $this->repository->update($id, $request->only([
                'is_administrative',
                'send_court',
                'type',
                'send_mib',
                'send_chora'
            ]));

        } catch (\Exception $e) {
            throw $e;
        }
    }

    public function confirmRegulation($id)
    {
        try {
            $this->repository->changeStatus($id, MonitoringStatusEnum::DONE->value);
            $monitoring = $this->repository->update($id, ['step' => Step::FOUR]);
            $this->createHistory($monitoring, MonitoringHistoryType::CONFIRM_REGULATION);
            return $monitoring;
        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function rejectRegulation($id, Request $request)
    {
        try {
            $monitoring =  $this->repository->changeStatus($id, MonitoringStatusEnum::FORMED->value);
            $this->createHistory($monitoring, type:MonitoringHistoryType::REJECT_REGULATION_NOT_DETECTED, comment: $request['comment']);
            return $monitoring;
        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function count($user, $roleId,$filters = [])
    {
        try {
            $data = $this->repository->all($user, $roleId);
            $query = $this->repository->filter($data, $filters);

            if ($filters['type'] == 1){
                return [
                    'all' => $query->clone()->count(),
                    'enter_result' => $query->clone()->where('type', $filters['type'])->where('monitoring_status_id', MonitoringStatusEnum::ENTER_RESULT->value)->count(),
                    'confirm_not_defect' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::CONFIRM_DEFECT->value)->count(),
                    'not_defect' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::NOT_DEFECT->value)->count(),
                    'defect' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::DEFECT->value)->count(),
                ];
            }elseif ($filters['type'] == 2){
                return [
                    'all' => $query->clone()->count(),
                    'formed' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::FORMED->value)->count(),
                    'administrative' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::ADMINISTRATIVE->value)->count(),
                    'done' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::DONE->value)->count(),
                    'hmqo' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::HMQO->value)->count(),
                    'confirm_result' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::CONFIRM_RESULT->value)->count(),
                    'court' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::COURT->value)->count(),
                    'mib' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::MIB->value)->count(),
                    'sryx' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::SRYX->value)->count(),
                    'fixed' => $query->clone()->where('monitoring_status_id', MonitoringStatusEnum::FIXED->value)->count(),
                ];
            }
            return null;

        }catch (\Exception $exception){
            throw  $exception;
        }
    }

    public function createThird($id, ViolationRequest $request)
    {
        try {
            foreach ($request->violations as $data) {
                $violation = $this->repository->createThird($id, $data);
                if (isset($data['images']))
                {
                    $this->saveImages($violation, $data['images'], 'violation/images');
                }
                if (isset($data['docs'])){
                    $this->saveFiles($violation, $data['docs'], 'violation/files');
                }
            }
            $monitoring = $this->repository->findById($id);
            if ($monitoring->monitoring_type_id == 3){
                $this->sendMyHome($monitoring->id);
            }

        } catch (\Exception $exception) {
            throw  $exception;
        }
    }

    public function fine($monitoringId)
    {
        $data['monitoring_status_id'] = MonitoringStatusEnum::ADMINISTRATIVE->value;
        $data['is_administrative'] = true;
        $data['type'] = 2;
        $this->repository->update($monitoringId, $data);
        $monitoring = $this->findById($monitoringId);
        $this->createHistory($monitoring, MonitoringHistoryType::FINE);
    }


    private function saveImages($model, ?array $images, $filePath)
    {
        $paths = array_map(fn($image) => $this->fileService->uploadImage($image, $filePath), $images);
        $model->images()->createMany(array_map(fn($path) => ['url' => $path], $paths));
    }

    private function saveFiles($model, ?array $files, $filePath)
    {
        if (!empty($files)) {
            $paths = array_map(fn($file) => $this->fileService->uploadImage($file, $filePath), $files);
            $model->documents()->createMany(array_map(fn($path) => ['url' => $path], $paths));
        }
    }

    private function saveInspectionFiles(Monitoring $monitoring, ?array $files): void
    {
        if (!empty($files)) {
            $monitoring->update([
                'inspection_files' => array_map(
                    fn($file) => ['url' => $this->fileService->uploadFile($file, 'monitoring/inspection-files')],
                    array_values($files)
                ),
            ]);
        }
    }

    public function createHistory($monitoring, $type, $comment = "", $meta = null)
    {
        return $this->historyService->createHistory(
            guid: $monitoring->id,
            status: $monitoring->monitoring_status_id->value,
            type: $type,
            date: null,
            comment: $comment,
            additionalInfo: $meta
        );
    }

    public function sendMyHome($monitoringId)
    {
        try {
            $monitoring = $this->findById($monitoringId);
            $data =  [
                'monitoringId' => $monitoring->id,
                'created_at' => $monitoring->created_at,
                'status' => $monitoring->status ? [
                    'id' => $monitoring->monitoring_status_id,
                    'name' => $monitoring->status->name,
                ] : null,
                'bsk_name' => $monitoring->bsk_name,
                'bsk_inn' => $monitoring->bsk_inn,
                'user' => $monitoring->user ? [
                    'id' => $monitoring->user_id,
                    'name' => $monitoring->user->full_name
                ] : null,
                'company' => $monitoring->company ? [
                    'id' => $monitoring->company_id,
                    'name' => $monitoring->company->company_name
                ] : null,
                'apartment' => $monitoring->apartment ? [
                    'id' => $monitoring->apartment_id,
                    'name' => $monitoring->apartment->home_name
                ] : null,
                'lat' => $monitoring->lat,
                'long' => $monitoring->long,
                'address' => $monitoring->address_commit,
                'regulations' => $monitoring->regulation ? RegulationResource::make($monitoring->regulation) : null,
                'violations' => $monitoring->violation ? ViolationResource::make($monitoring->violation) : null,
                'fine' => $monitoring->fine ? FineResource::make($monitoring->fine) : null,
                'pdf' => URL::to('/monitoring-pdf') . '/' . $monitoring->id
            ];

            return Http::withBasicAuth('Gasn_2026_ADM@as45', 'dyuZh7ZtAtdVUaDI')
                ->post('https://api-meninguyim.kommunal.uz/api/get-info-administrative', $data);
        }catch (\Exception $exception){
            return null;
        }
    }

    public function sendHome($monitoring)
    {
        try {
            $data =  [
                'monitoringId' => $monitoring->id,
                'created_at' => $monitoring->created_at,
                'status' => $monitoring->status ? [
                    'id' => $monitoring->monitoring_status_id,
                    'name' => $monitoring->status->name,
                ] : null,
                'bsk_name' => $monitoring->bsk_name,
                'bsk_inn' => $monitoring->bsk_inn,
                'user' => $monitoring->user ? [
                    'id' => $monitoring->user_id,
                    'name' => $monitoring->user->full_name
                ] : null,
                'company' => $monitoring->company ? [
                    'id' => $monitoring->company_id,
                    'name' => $monitoring->company->company_name
                ] : null,
                'apartment' => $monitoring->apartment ? [
                    'id' => $monitoring->apartment_id,
                    'name' => $monitoring->apartment->home_name
                ] : null,
                'lat' => $monitoring->lat,
                'long' => $monitoring->long,
                'address' => $monitoring->address_commit,
                'regulations' => $monitoring->regulation ? RegulationResource::make($monitoring->regulation) : null,
                'violations' => $monitoring->violation ? ViolationResource::make($monitoring->violation) : null,
                'fine' => $monitoring->fine ? FineResource::make($monitoring->fine) : null,
                'pdf' => URL::to('/monitoring-pdf') . '/' . $monitoring->id
            ];

            return Http::withBasicAuth('uyjoynazorat', "nC{'LQ2hfuotx#hVqFm7")
                ->post('https://api-meninguyim.kommunal.uz/api/external/uy-joy-nazorat/status-update', $data);
        }catch (\Exception $exception){
            return null;
        }
    }

}
