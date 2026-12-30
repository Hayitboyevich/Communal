<?php

namespace Modules\Apartment\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Apartment\Enums\OffenderTypeEnum;
use Modules\Apartment\Models\MonitoringBase;
use Modules\Water\Const\Step;
use Modules\Water\Enums\ProtocolStatusEnum;

class MonitoringCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }


    public function rules(): array
    {
        $requiredForEntrepreneur = Rule::requiredIf(fn() => $this->isEntrepreneurBase());

        return [
            'monitoring_type_id' => 'required|integer|exists:monitoring_types,id',
            'monitoring_base_id' => 'required|integer|exists:monitoring_bases,id',
            'company_id' => 'sometimes',
            'apartment_id' => 'sometimes',
            // apartments da yo'q, kadastr API dan topilgan uy (/info/apartment?type=3, source=cadastr)
            'cadastral_number' => 'sometimes|nullable|string|max:64',
            'region_id' => 'required|integer|exists:regions,id',
            'district_id' => 'required|integer|exists:districts,id',
            // Xonadon raqami (kvartira): faqat "xonadon" belgilanganda majburiy
            'is_home' => 'required|boolean',
            'address_commit' => [Rule::requiredIf(fn() => $this->boolean('is_home')), 'nullable'],
            // "Tadbirkorni o'rganish" asosi tanlanganda majburiy
            'inspection_number' => [$requiredForEntrepreneur, 'nullable', 'string', 'max:255'],
            'offender_type' => [$requiredForEntrepreneur, 'nullable', Rule::enum(OffenderTypeEnum::class)],
            'inspection_files' => 'sometimes|nullable|array',
            'inspection_files.*' => 'file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,webp,heic',
            'lat' => 'required|string',
            'long' => 'required|string',
            'images' => 'required|array',
            'docs' => 'sometimes',
            'user_id' => 'required|integer|exists:users,id',
            'role_id' => 'required|integer|exists:users,id',
            'monitoring_status_id' => 'required|integer|exists:protocol_statuses,id',
            'type' => 'required',
            'bsk_type' => 'sometimes',
            'bsk_name' => 'sometimes',
            'bsk_inn' => 'sometimes',
            'address' => 'sometimes',
            'category' => 'required',
            'apartment_hidden_economy_id' => 'sometimes|integer|exists:apartment_hidden_economies,id',
        ];
    }

    protected function prepareForValidation()
    {
        $user = Auth::user();
        $this->merge([
            'user_id' => Auth::id(),
            'role_id' => $user->getRoleFromToken(),
            'monitoring_status_id' => ProtocolStatusEnum::ENTER_RESULT->value,
            'step' => Step::ONE,
            'type' => Step::ONE,
            'category' => Step::ONE,
            // multipart dan "true"/"1"/"on" bo'lib kelishi mumkin, yuborilmasa false
            'is_home' => $this->boolean('is_home'),
        ]);
    }

    private function isEntrepreneurBase(): bool
    {
        $baseId = filter_var($this->input('monitoring_base_id'), FILTER_VALIDATE_INT);

        return $baseId !== false
            && MonitoringBase::query()->find($baseId)?->name === MonitoringBase::ENTREPRENEUR_NAME;
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Validation errors',
            'errors' => $validator->errors()
        ], 422));
    }
}
