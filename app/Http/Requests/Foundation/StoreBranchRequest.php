<?php

namespace App\Http\Requests\Foundation;

use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Branch::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('code')) {
            $updates['code'] = strtoupper(trim((string) $this->input('code')));
        }

        foreach (['latitude', 'longitude', 'google_maps_url', 'work_start_time', 'work_end_time', 'attendance_radius_meters'] as $field) {
            if ($this->has($field)) {
                $raw = $this->input($field);
                $trimmed = is_string($raw) ? trim($raw) : $raw;
                $updates[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->user()?->company_id;

        return [
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('branches', 'code')->where(
                    static fn ($query) => $query->where('company_id', $companyId)
                ),
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'google_maps_url' => ['nullable', 'url', 'max:500'],
            'work_start_time' => ['nullable', 'date_format:H:i'],
            'work_end_time' => ['nullable', 'date_format:H:i'],
            'attendance_radius_meters' => ['nullable', 'integer', 'min:10', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
