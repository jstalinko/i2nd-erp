<?php

namespace App\Http\Requests\Catalog;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Unit::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('abbreviation')) {
            $this->merge(['abbreviation' => strtoupper(trim((string) $this->input('abbreviation')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()?->company_id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('units', 'abbreviation')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'precision' => ['required', 'integer', 'min:0', 'max:4'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
