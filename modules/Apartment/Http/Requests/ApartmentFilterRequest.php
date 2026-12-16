<?php

namespace Modules\Apartment\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Apartment\Enums\ApartmentsTypeEnum;

class ApartmentFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'apartment_type' => ['bail','sometimes', Rule::enum(ApartmentsTypeEnum::class)->only([
                ApartmentsTypeEnum::BOSHQARUVSIZ, ApartmentsTypeEnum::OOB
            ])],
            'company_id' => 'bail|sometimes|integer|exists:companies,company_id',
            'region_id' => ['bail', Rule::requiredIf(fn() => $this->filled('apartment_type')),'integer', 'exists:regions,id'],
            'district_id' => ['bail', Rule::requiredIf(fn() => $this->filled('apartment_type') && $this->filled('region_id')),'integer',
                Rule::exists('districts', 'id')->where('region_id', $this->input('region_id'))],
            'page' => 'sometimes|integer',
            'per_page' => 'sometimes|integer',
            // 1 — manzil (full_address), 2 — home_id, 3 — kadastr raqami (yangi yoki eski)
            'type' => ['bail', 'sometimes', 'integer', Rule::in([self::TYPE_ADDRESS, self::TYPE_HOME_ID, self::TYPE_CADASTR])],
            'search' => ['bail', 'required_with:type', 'string', 'max:255',
                Rule::when((int) $this->input('type') === self::TYPE_HOME_ID, ['regex:/^\d{1,10}$/'])],
        ];
    }

    public const TYPE_ADDRESS = 1;
    public const TYPE_HOME_ID = 2;
    public const TYPE_CADASTR = 3;

    protected function prepareForValidation(): void
    {
        if ($this->has('search')) {
            $this->merge(['search' => trim((string) $this->input('search'))]);
        }
    }
}
