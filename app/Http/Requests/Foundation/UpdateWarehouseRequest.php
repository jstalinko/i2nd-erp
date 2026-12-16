<?php

namespace App\Http\Requests\Foundation;

use App\Enums\WarehouseType;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = $this->route('warehouse');

        return $warehouse !== null && ($this->user()?->can('update', $warehouse) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }

        if ($this->has('type')) {
            $this->merge([
                'type' => strtoupper(trim((string) $this->input('type'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Warehouse $warehouse */
        $warehouse = $this->route('warehouse');
        $companyId = $this->user()?->company_id;
        $targetBranchId = $this->input('branch_id', $warehouse->branch_id);

        return [
            'branch_id' => [
                'required',
                'integer',
                Rule::exists('branches', 'id')->where(
                    static fn ($query) => $query->where('company_id', $companyId)
                ),
            ],
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('warehouses', 'code')
                    ->where(static fn ($query) => $query->where('branch_id', $targetBranchId))
                    ->ignore($warehouse->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(WarehouseType::class)],
            'address' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'allow_code_change' => ['sometimes', 'boolean'],
        ];
    }
}
