<?php

namespace App\Http\Requests\Catalog;

use App\Enums\ProductCondition;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Product|null $product */
        $product = $this->route('product');

        return $product !== null && ($this->user()?->can('update', $product) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if ($this->has('sku')) {
            $merged['sku'] = strtoupper(trim((string) $this->input('sku')));
        }
        if ($this->has('condition')) {
            $merged['condition'] = strtoupper(trim((string) $this->input('condition')));
        }
        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');
        /** @var ProductVariant $variant */
        $variant = $this->route('variant');

        return [
            'sku' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('product_variants', 'sku')
                    ->where(static fn ($q) => $q->where('product_id', $product->id))
                    ->ignore($variant->id),
            ],
            'variant_name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:80'],
            'capacity' => ['nullable', 'string', 'max:80'],
            'condition' => ['required', Rule::enum(ProductCondition::class)],
            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(static fn ($q) => $q->where('company_id', $product->company_id)),
            ],
            'default_selling_price' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
