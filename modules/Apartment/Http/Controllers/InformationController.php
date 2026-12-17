<?php

namespace Modules\Apartment\Http\Controllers;

use App\Constants\ErrorMessage;
use App\Enums\UserRoleEnum;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\BaseController;
use App\Models\Place;
use Illuminate\Http\JsonResponse;
use Modules\Apartment\Http\Enums\ApartmentHiddenEconomyTypeEnum;
use Modules\Apartment\Http\Requests\ApartmentFilterRequest;
use Modules\Apartment\Http\Requests\ApartmentHiddenEconomyRequest;
use Modules\Apartment\Http\Resources\ApartmentResource;
use Modules\Apartment\Http\Resources\CompanyResource;
use Modules\Apartment\Http\Resources\MonitoringBaseResource;
use Modules\Apartment\Http\Resources\MonitoringStatusResource;
use Modules\Apartment\Http\Resources\MonitoringTypeResource;
use Modules\Apartment\Http\Resources\PlaceResource;
use Modules\Apartment\Http\Resources\ViolationTypeResource;
use Modules\Apartment\Models\Apartment;
use Modules\Apartment\Models\Company;
use Modules\Apartment\Models\MonitoringBase;
use Modules\Apartment\Models\MonitoringStatus;
use Modules\Apartment\Models\MonitoringType;
use Modules\Apartment\Models\ViolationType;
use Modules\Apartment\Models\WorkType;
use Modules\Apartment\Services\CadastrService;

class InformationController extends BaseController
{
    public function place($id = null): JsonResponse
    {
        try {
            return $this->sendSuccess(PlaceResource::collection(Place::query()->where('monitoring_type_id', $id)->get()), 'Place list');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function violationType($id = null): JsonResponse
    {
        try {
            return $this->sendSuccess(ViolationTypeResource::collection(ViolationType::query()->where('place_id', $id)->get()), 'Violation type list');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function monitoringType($id = null): JsonResponse
    {
        try {
            return $this->sendSuccess(MonitoringTypeResource::collection(MonitoringType::all()), 'Monitoring type list');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function monitoringBase($id = null): JsonResponse
    {
        try {
            return $this->sendSuccess(MonitoringBaseResource::collection(MonitoringBase::all()), 'Monitoring base list');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function company($id = null): JsonResponse
    {
        try {
            $filters = request()->only(['district_id', 'region_id', 'company_name']);
            $companies = Company::query()
                ->when(!empty($filters['district_id']), function ($query) use ($filters) {
                    $query->where('district_id', $filters['district_id']);
                })
                ->when(!empty($filters['region_id']), function ($query) use ($filters) {
                    $query->where('region_id', $filters['region_id']);
                })
                ->when(!empty($filters['company_name']), function ($query) use ($filters) {
                    $query->where('company_name', 'like', '%' . $filters['company_name'] . '%');
                })
                ->get();
            return $this->sendSuccess(CompanyResource::collection($companies), 'Company list');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    /**
     * type yo'q — eski xatti-harakat (region/district company orqali).
     * type=1 — full_address bo'yicha qidiruv (region_id/district_id — uyning o'zidagi);
     * type=2 — home_id bo'yicha;
     * type=3 — cadastral_number yoki old_cadaster_number bo'yicha; bizda bo'lmasa va so'rov mobildan
     *          (X-Client: mobile) kelgan bo'lsa — kadastr API dan ma'lumot qaytariladi
     *          (source=cadastr, id/home_id = null). Apartment YARATILMAYDI — mobil monitoringni
     *          cadastral_number bilan yaratadi. Webda kadastr API ga murojaat qilinmaydi.
     *
     * Inspektor (REGION_SCOPED_ROLES) uchun: type=1 faqat o'z viloyati bo'yicha filtrlanadi;
     * type=2/3 da topilgan uy (yoki kadastr API natijasi) boshqa viloyatga tegishli bo'lsa —
     * "Hududga tegishli emas" (403).
     */
    public function apartment(ApartmentFilterRequest $request, CadastrService $cadastr, $id = null): JsonResponse
    {
        $validated = $request->validated();
        $type = isset($validated['type']) ? (int) $validated['type'] : null;
        $search = $validated['search'] ?? null;
        $regionScope = $type !== null ? $this->userRegionScope() : null;

        try {
            $query = Apartment::query()
                ->when(
                    $type === null && (!empty($validated['region_id']) || !empty($validated['district_id'])),
                    function ($query) use ($validated) {
                        $query->whereHas('company', function ($query) use ($validated) {
                            $query
                                ->when($validated['region_id'] ?? null, fn($q, $regionId) => $q->where('region_id', $regionId))
                                ->when($validated['district_id'] ?? null, fn($q, $districtId) => $q->where('district_id', $districtId));
                        });
                    }
                )
                ->when($type === ApartmentFilterRequest::TYPE_ADDRESS, function ($query) use ($validated, $search, $regionScope) {
                    $like = '%' . addcslashes($search, '%_\\') . '%';
                    $query
                        ->when($regionScope, fn($q) => $this->whereInRegion($q, $regionScope))
                        ->when($validated['region_id'] ?? null, fn($q, $regionId) => $q->where('region_id', $regionId))
                        ->when($validated['district_id'] ?? null, fn($q, $districtId) => $q->where('district_id', $districtId))
                        ->where(fn($q) => $q
                            ->where('full_address', 'ilike', $like)
                            // full_address faqat GASN dan kelgan uylarda bor
                            ->orWhereRaw("concat_ws(' ', street_name, home_name) ilike ?", [$like]));
                })
                ->when($type === ApartmentFilterRequest::TYPE_HOME_ID, fn($q) => $q->where('home_id', (int) $search))
                ->when($type === ApartmentFilterRequest::TYPE_CADASTR, fn($q) => $this->whereCadastr($q, [$search]))
                ->when($validated['apartment_type'] ?? null, fn($q, $type) => $q->where('apartment_type', $type))
                ->when($validated['company_id'] ?? null, fn($q, $companyId) => $q->where('company_id', $companyId))
                ->orderBy('id', 'desc');

            $exactSearch = in_array($type, [ApartmentFilterRequest::TYPE_HOME_ID, ApartmentFilterRequest::TYPE_CADASTR], true);

            // Kadastr API ga faqat mobil ilovadan kelgan so'rovda murojaat qilinadi; webda faqat bizdagi uylar
            if ($type === ApartmentFilterRequest::TYPE_CADASTR && $this->isMobileClient($request) && !(clone $query)->exists()) {
                return $this->cadastrFallback($request, $cadastr, $search, $regionScope);
            }

            if ($exactSearch && $regionScope) {
                $scoped = $this->whereInRegion(clone $query, $regionScope);
                if ((clone $query)->exists() && !(clone $scoped)->exists()) {
                    return $this->notInRegion();
                }
                $query = $scoped;
            }

            return $this->apartmentResponse($request, $query);
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    /** Mobil ilova har bir so'rovda shu header'ni yuboradi */
    private const CLIENT_HEADER = 'X-Client';
    private const CLIENT_MOBILE = 'mobile';

    private function isMobileClient(ApartmentFilterRequest $request): bool
    {
        return strtolower(trim((string) $request->header(self::CLIENT_HEADER))) === self::CLIENT_MOBILE;
    }

    /** Qidiruvi o'z viloyati bilan cheklanadigan rollar */
    private const REGION_SCOPED_ROLES = [UserRoleEnum::APARTMENT_INSPECTOR->value];

    /**
     * Foydalanuvchi cheklangan rolda bo'lsa — uning region_id si, aks holda null.
     * Rolni aniqlab bo'lmasa — cheklangan deb hisoblanadi.
     */
    private function userRegionScope(): ?int
    {
        $user = Auth::user();
        if (!$user || !$user->region_id) return null;

        try {
            $roleId = (int) $user->getRoleFromToken();
        } catch (\Throwable) {
            return (int) $user->region_id;
        }

        return in_array($roleId, self::REGION_SCOPED_ROLES, true) ? (int) $user->region_id : null;
    }

    /**
     * Uyning viloyati: apartments.region_id, u bo'sh bo'lsa — kompaniyaning region_id si
     * (region_id hozircha faqat GASN dan kelgan uylarda to'ldirilgan).
     */
    private function whereInRegion($query, int $regionId)
    {
        return $query->where(fn($q) => $q
            ->where('apartments.region_id', $regionId)
            ->orWhere(fn($q) => $q
                ->whereNull('apartments.region_id')
                ->whereHas('company', fn($c) => $c->where('region_id', $regionId))));
    }

    private function notInRegion(): JsonResponse
    {
        return $this->sendError('Hududga tegishli emas', [], 403);
    }

    private function whereCadastr($query, array $numbers)
    {
        $numbers = array_values(array_unique(array_filter($numbers)));

        return $query->where(fn($q) => $q
            ->whereIn('cadastral_number', $numbers)
            ->orWhereIn('old_cadaster_number', $numbers));
    }

    /**
     * Bizda topilmagan kadastr: API dan olib, mobilga bizning formatda qaytaradi.
     * API yangi raqamni ham, eskisini ham qaytaradi — bizda boshqa formatda saqlangan bo'lsa, o'sha uy qaytadi.
     */
    private function cadastrFallback(ApartmentFilterRequest $request, CadastrService $cadastr, string $search, ?int $regionScope): JsonResponse
    {
        $data = $cadastr->find($search);

        if (!$data) {
            return $this->apartmentResponse($request, collect(), 'Kadastr raqami topilmadi');
        }

        $local = $this->whereCadastr(Apartment::query(), [$data['cad_number'] ?? null, $data['cad_number_old'] ?? null])
            ->orderBy('id', 'desc');
        if ($local->exists()) {
            if ($regionScope) {
                $local = $this->whereInRegion($local, $regionScope);
                if (!(clone $local)->exists()) return $this->notInRegion();
            }
            return $this->apartmentResponse($request, $local);
        }

        $item = $cadastr->toApartment($data);
        if ($regionScope && $item['region_id'] !== $regionScope) {
            return $this->notInRegion();
        }

        return $this->apartmentResponse($request, collect([$item]), 'Cadastr');
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Support\Collection $source
     *        Builder — bizdagi uylar; Collection — tayyor massivlar (kadastr natijasi)
     */
    private function apartmentResponse(ApartmentFilterRequest $request, $source, string $message = 'Apartment list'): JsonResponse
    {
        $isQuery = !$source instanceof \Illuminate\Support\Collection;

        if ($isQuery) {
            // company_name, region_name, district_name uchun (N+1 bo'lmasligi uchun)
            $source->with(['company:id,company_id,company_name', 'region:id,name_uz', 'district:id,name_uz']);
        }

        if (!$request->filled('per_page')) {
            return $this->sendSuccess($isQuery ? ApartmentResource::collection($source->get()) : $source->values(), $message);
        }

        if ($isQuery) {
            $apartments = $source->paginate($request->validated('per_page'))->withQueryString();
            $items = ApartmentResource::collection($apartments);
        } else {
            $apartments = new \Illuminate\Pagination\LengthAwarePaginator($source->values(), $source->count(), (int) $request->validated('per_page'));
            $items = $source->values();
        }

        return $this->sendSuccess([
            'items' => $items,
            'pagination' => [
                'current_page' => $apartments->currentPage(),
                'per_page'     => $apartments->perPage(),
                'total'        => $apartments->total(),
                'last_page'    => $apartments->lastPage(),
            ],
        ], $message);
    }

    public function monitoringStatus($id = null): JsonResponse
    {
        try {
            return $this->sendSuccess(MonitoringStatusResource::collection(MonitoringStatus::all()), 'Monitoring Status List');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function workType($id = null): JsonResponse
    {
        try {
            $data = WorkType::all();
            return $this->sendSuccess($data, 'Work Type List');
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function fines()
    {
        try {
            $inn = request('inn');

        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage());
        }
    }

    public function apartmentHiddenEconomy(ApartmentHiddenEconomyRequest $request, $id = null)
    {
        $user = $this->user;
        $role_id = $this->roleId;
        if (!$id) {
            $validated = $request->validated();
            $monitoring_type_id = $validated['monitoring_type_id'];
            $per_page = $validated['per_page'] ?? 10;
            $page = $validated['page'] ?? 1;
            $place_id = $validated['place_id'] ?? null;
            if (!is_null($place_id) && in_array(10, $place_id)) {
                $place_id = [8, 9];
            } elseif (!is_null($place_id) && in_array(8, $place_id) && in_array(9, $place_id)) {
                $place_id = [10];
            }
            if ($role_id == UserRoleEnum::APARTMENT_MANAGER->value or $role_id == UserRoleEnum::APARTMENT_VIEWER->value) {
                $monitorings_filter = function ($query) use ($place_id, $validated, $monitoring_type_id) {
                    $query->when($monitoring_type_id == 1, function ($query) use ($monitoring_type_id, $validated) {
                        $query->where('monitoring_type_id', $monitoring_type_id)
                            ->where(function ($query) use ($monitoring_type_id, $validated) {
                                $query->whereHas('regulation', function ($query) {
                                    $query->whereIn('place_id', [1, 2]);
                                })->orWhereHas('apartmentHiddenEconomy', function ($query) use ($monitoring_type_id) {
                                    $query->where('monitoring_type_id', $monitoring_type_id);
                                })->with('regulation');
                            });
                    })->when($monitoring_type_id == 2, function ($query) use ($monitoring_type_id, $validated, $place_id) {
                        $query->where('monitoring_type_id', $monitoring_type_id)
                            ->where(function ($query) use ($monitoring_type_id, $validated, $place_id) {
                                $query->whereHas('regulation', function ($query) use ($place_id) {
                                    $query->whereIn('place_id', $place_id);
                                })->orWhereHas('apartmentHiddenEconomy', function ($query) use ($monitoring_type_id) {
                                    $query->when(!empty($place_id) && in_array(8, $place_id) && in_array(9, $place_id), function ($query) use ($monitoring_type_id) {
                                        $query->where(['monitoring_type_id' => $monitoring_type_id, 'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::TOM->value]);
                                    })->when(!empty($place_id) && in_array(10, $place_id), function ($query) use ($monitoring_type_id) {
                                        $query->where(['monitoring_type_id' => $monitoring_type_id, 'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::FASAD->value]);
                                    });
                                })
                                    ->with('regulation');
                            });
                    });
                };
                $hidden_economy_filter = function ($query) use ($place_id, $monitoring_type_id) {
                    $query->when($monitoring_type_id == 1, function ($query) use ($monitoring_type_id) {
                        $query->where('monitoring_type_id', $monitoring_type_id);
                    })->when(!empty($place_id) && in_array(8, $place_id) && in_array(9, $place_id), function ($query) use ($monitoring_type_id, $place_id) {
                        $query->where(['monitoring_type_id' => $monitoring_type_id, 'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::TOM->value]);
                    })->when(!empty($place_id) && in_array(10, $place_id), function ($query) use ($monitoring_type_id, $place_id) {
                        $query->where(['monitoring_type_id' => $monitoring_type_id, 'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::FASAD->value]);
                    });
                };
                $apartments = Apartment::query()->where('home_integration', 1)
                    ->when(!empty($validated['status']) and $validated['status'] == 1,
                        fn($q) => $q->whereDoesntHave('monitorings', $monitorings_filter)->whereDoesntHave('apartmentHiddenEconomy', $hidden_economy_filter)
                    )->when(!empty($validated['status']) and $validated['status'] == 2,
                        fn($q) => $q->where(function ($q) use ($monitorings_filter, $hidden_economy_filter) {
                            $q->whereHas('monitorings', $monitorings_filter)->orWhereHas('apartmentHiddenEconomy', $hidden_economy_filter);
                        })
                    )->when($role_id == UserRoleEnum::APARTMENT_MANAGER->value,
                        fn($q) => $q->whereHas('company', fn($q) => $q->where('region_id', $user->region_id)))
                    ->with(['monitorings' => $monitorings_filter, 'company.region', 'company.district',
                        'monitorings.monitoringType', 'monitorings.status',
                        'monitorings.base', 'monitorings.user', 'monitorings.documents',
                        'apartmentHiddenEconomy' => $hidden_economy_filter])
                    ->when(!empty($validated['region_id']), fn($q) => $q->whereHas('company',
                        fn($q) => $q->where('region_id', $validated['region_id'])))
                    ->when(!empty($validated['district_id']), fn($q) => $q->whereHas('company',
                        fn($q) => $q->where('district_id', $validated['district_id'])))
                    ->when(!empty($validated['company_id']), fn($q) => $q->where('company_id', $validated['company_id']))
                    ->when(!empty($validated['home_id']), fn($q) => $q->where('home_id', $validated['home_id']))
                    ->paginate($per_page, ['*'], 'page', $page);
                $apartments->getCollection()->transform(function ($apartment) {
                    $apartment->setRelation(
                        'apartmentHiddenEconomy',
                        $apartment->apartmentHiddenEconomy->first()
                    );
                    return $apartment;
                });
                return $this->sendSuccess($apartments->items(), 'Apartment list', meta: pagination($apartments));
            } elseif ($role_id == UserRoleEnum::APARTMENT_INSPECTOR->value) {
                $apartments = Apartment::query()->where('home_integration', 1)
                    ->whereHas('apartmentHiddenEconomy', function ($query) use ($place_id, $user) {
                        $query->where('user_id', $user->id);
                        if (is_null($place_id)) {
                            $query->where('monitoring_type_id', 1);
                        } elseif (in_array(8, $place_id) && in_array(9, $place_id)) {
                            $query->where([
                                'monitoring_type_id' => 2,
                                'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::TOM->value,
                            ]);
                        } elseif (in_array(10, $place_id)) {
                            $query->where([
                                'monitoring_type_id' => 2,
                                'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::FASAD->value,
                            ]);
                        }
                    })
                    ->when(!empty($validated['type']), fn($q) => $q->whereHas('apartmentHiddenEconomy.monitoring',
                        fn($q) => $q->where('type', $validated['type'])))
                    ->when(!empty($validated['is_administrative']), fn($q) => $q->whereHas('apartmentHiddenEconomy.monitoring',
                        fn($q) => $q->where('is_administrative', $validated['is_administrative'])))
                    ->when(!empty($validated['district_id']), fn($q) => $q->whereHas('company',
                        fn($q) => $q->where('district_id', $validated['district_id'])))
                    ->when(!empty($validated['id']), fn($q) => $q->where('home_id', $validated['id']))
                    ->when(!empty($validated['address']), fn($q) => $q->whereRaw(
                        "CONCAT(street_name, ' ', home_name) ILIKE ?",
                        ["%{$validated['address']}%"]
                    ))
                    ->with(['company.region', 'company.district', 'apartmentHiddenEconomy' => function ($query) use ($place_id, $user) {
                        $query->where('user_id', $user->id);

                        if (is_null($place_id)) {
                            $query->where('monitoring_type_id', 1);
                        } elseif (in_array(8, $place_id) && in_array(9, $place_id)) {
                            $query->where([
                                'monitoring_type_id' => 2,
                                'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::TOM->value,
                            ]);
                        } elseif (in_array(10, $place_id)) {
                            $query->where([
                                'monitoring_type_id' => 2,
                                'hidden_economy_type' => ApartmentHiddenEconomyTypeEnum::FASAD->value,
                            ]);
                        }
                    }, 'apartmentHiddenEconomy.monitoringType',
                        'apartmentHiddenEconomy.monitoring.status'])
                    ->orderBy('id', 'desc')
                    ->paginate($per_page, ['*'], 'page', $page);
                $apartments->getCollection()->transform(function ($apartment) {
                    $apartment->setRelation(
                        'apartmentHiddenEconomy',
                        $apartment->apartmentHiddenEconomy->first()
                    );
                    return $apartment;
                });
                return $this->sendSuccess($apartments->items(), 'Apartment list', meta: pagination($apartments));
            }

        }
        return $this->sendSuccess(Apartment::query()->with(['company.region', 'company.district', 'apartmentHiddenEconomy.monitoringType'])->where('home_id', $id)->first(), 'Apartment retrieved successfully.');
    }

}
