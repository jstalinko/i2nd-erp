<?php

namespace App\Http\Requests\Catalog;

use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Unit|null $unit */
        $unit = $this->route('unit');

        return $unit !== null && ($this->user()?->can('update', $unit) ?? false);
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
        /** @var Unit $unit */
        $unit = $this->route('unit');

        return [
            'name' => ['required', 'string', 'max:100'],
            'abbreviation' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('units', 'abbreviation')
                    ->where(static fn ($q) => $q->where('company_id', $unit->company_id))
                    ->ignore($unit->id),
            ],
            'precision' => ['required', 'integer', 'min:0', 'max:4'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
