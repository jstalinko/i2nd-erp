<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxPerPage = (int) config('public_api.pagination.max_per_page', 50);

        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', 'max:80'],
            'brand_id' => ['nullable', 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:80'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'branch' => ['nullable', 'string', 'max:160'],
            'featured' => ['nullable', 'boolean'],
            'available_only' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(['featured', 'newest', 'name_asc', 'name_desc', 'price_asc', 'price_desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.$maxPerPage],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['featured', 'available_only'] as $flag) {
            if ($this->has($flag) && is_string($this->input($flag))) {
                $val = strtolower(trim((string) $this->input($flag)));
                if (in_array($val, ['true', '1', 'yes'], true)) {
                    $this->merge([$flag => true]);
                } elseif (in_array($val, ['false', '0', 'no'], true)) {
                    $this->merge([$flag => false]);
                }
            }
        }
    }
}
