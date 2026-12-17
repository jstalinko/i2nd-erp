<?php

namespace App\Http\Requests\Catalog;

use App\Enums\BarcodeType;
use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];
        if ($this->has('sku')) {
            $merged['sku'] = strtoupper(trim((string) $this->input('sku')));
        }
        if ($this->has('product_type')) {
            $merged['product_type'] = strtoupper(trim((string) $this->input('product_type')));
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
        $companyId = $this->user()?->company_id;

        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'sku' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('products', 'sku')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:255'],
            'product_type' => ['required', Rule::enum(ProductType::class)],
            'description' => ['nullable', 'string', 'max:2000'],
            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'initial_variant' => ['nullable', 'array'],
            'initial_variant.sku' => ['required_with:initial_variant', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'initial_variant.variant_name' => ['required_with:initial_variant', 'string', 'max:255'],
            'initial_variant.color' => ['nullable', 'string', 'max:80'],
            'initial_variant.capacity' => ['nullable', 'string', 'max:80'],
            'initial_variant.condition' => ['nullable', Rule::enum(ProductCondition::class)],
            'initial_variant.unit_id' => [
                'required_with:initial_variant',
                'integer',
                Rule::exists('units', 'id')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'initial_variant.default_selling_price' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'initial_variant.barcode' => [
                'nullable',
                'string',
                'max:120',
                Rule::unique('product_barcodes', 'barcode')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'initial_variant.barcode_type' => ['nullable', Rule::enum(BarcodeType::class)],
        ];
    }
}
